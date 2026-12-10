<?php

namespace Tests\Feature\Security;

use App\Models\Permission;
use App\Models\Role;
use App\Providers\TelescopeServiceProvider;
use App\Models\User;
use App\Notifications\TwoFactorChangedNotification;
use App\Services\Auth\Totp;
use App\Services\Auth\TwoFactor;
use App\Support\NovaAccess;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Laravel\Telescope\EntryType;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Pentest V3 / V8 : accès à Nova par la permission NOVA ACCES et second
 * facteur TOTP exigé sur toutes les routes Nova.
 */
class NovaTwoFactorTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Cache::flush();
        config(['two_factor.nova_enabled' => true, 'two_factor.trust_days' => 30]);
    }

    private function userWithRoles(array $roles): User
    {
        $user = User::factory()->create(['email' => uniqid('nova') . '@exemple.ci']);
        foreach ($roles as $role) {
            DB::table('role_user')->insert([
                'role_id' => (string) Role::firstOrCreate(['name' => $role])->id,
                'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // fresh() : l'id d'un modèle juste créé est un objet Uuid, celui lu en
        // base une chaîne — comme en production.
        return $user->fresh();
    }

    private function novaUser(): User
    {
        return $this->userWithRoles(['DEVELOPER', NovaAccess::ROLE]);
    }

    private function enrolledNovaUser(string $secret = null): User
    {
        $user = $this->novaUser();
        $user->forceFill([
            'two_factor_secret' => $secret ?? Totp::generateSecret(),
            'two_factor_recovery_codes' => [hash('sha256', 'AAAAA-BBBBB'), hash('sha256', 'CCCCC-DDDDD')],
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user->fresh();
    }

    private function currentCode(User $user, int $offset = 0): string
    {
        return Totp::codeAt($user->two_factor_secret, intdiv(time(), 30) + $offset);
    }

    /* ---------- Accès à Nova : permission NOVA ACCES ---------- */

    public function test_le_role_nova_donne_l_acces_et_un_developpeur_sans_ce_role_ne_l_a_plus()
    {
        $this->assertTrue(Gate::forUser($this->novaUser())->allows('viewNova'));
        $this->assertFalse(Gate::forUser($this->userWithRoles(['DEVELOPER']))->allows('viewNova'));
        $this->assertFalse(Gate::forUser($this->userWithRoles(['ADMINISTRATEUR']))->allows('viewNova'));
    }

    public function test_la_migration_donne_le_role_nova_aux_comptes_de_l_ancienne_liste_seulement()
    {
        $kone = User::where('username', 'kone')->first() ?? User::factory()->create(['username' => 'kone']);
        $autre = $this->userWithRoles(['DEVELOPER']);
        DB::table('role_user')->where('user_id', $kone->id)
            ->where('role_id', DB::table('roles')->where('name', NovaAccess::ROLE)->value('id'))->delete();

        require_once database_path('migrations/2026_12_10_120100_create_nova_access_permission.php');
        (new \CreateNovaAccessPermission())->up();
        (new \CreateNovaAccessPermission())->up(); // rejouable

        $this->assertTrue(NovaAccess::allows($kone->fresh()));
        $this->assertFalse(NovaAccess::allows($autre->fresh()));
        $this->assertSame(1, DB::table('role_user')->where('user_id', $kone->id)
            ->where('role_id', DB::table('roles')->where('name', NovaAccess::ROLE)->value('id'))->count());
    }

    public function test_un_compte_sans_nova_acces_recoit_403_et_pas_l_inscription()
    {
        // ADMINISTRATEUR et non DEVELOPER : un développeur s'inscrit (Horizon, Telescope).
        $this->actingAs($this->userWithRoles(['ADMINISTRATEUR']));

        $this->get('/admin')->assertForbidden();
        $this->get('/securite/deux-facteurs/activation')->assertForbidden();
    }

    /* ---------- Inscription ---------- */

    public function test_un_compte_nova_non_inscrit_est_envoye_vers_l_inscription()
    {
        $this->actingAs($this->novaUser());

        $this->get('/admin')->assertRedirect(route('backend.two-factor.setup'));
        $this->getJson('/nova-api/users')->assertForbidden()
            ->assertJson(['redirect' => route('backend.two-factor.setup')]);
    }

    public function test_l_inscription_active_le_second_facteur_et_remet_les_codes_de_secours_une_fois()
    {
        $user = $this->novaUser();
        $this->actingAs($user);

        $this->get('/securite/deux-facteurs/activation')->assertOk()->assertSee('<svg', false);
        $secret = session('two_factor.pending_secret');
        $this->assertNotEmpty($secret);
        $this->assertNull($user->fresh()->two_factor_secret, 'rien n\'est activé avant la confirmation');

        $this->post('/securite/deux-facteurs/activation', ['code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertNull($user->fresh()->two_factor_confirmed_at);

        $this->post('/securite/deux-facteurs/activation', ['code' => Totp::codeAt($secret, intdiv(time(), 30))])
            ->assertRedirect(route('backend.two-factor.recovery-codes'));

        $fresh = $user->fresh();
        $this->assertNotNull($fresh->two_factor_confirmed_at);
        $this->assertSame($secret, $fresh->two_factor_secret);
        // Chiffré en base : le secret n'y figure pas en clair.
        $this->assertStringNotContainsString($secret, (string) DB::table('users')->where('id', $user->id)->value('two_factor_secret'));
        $this->assertCount(8, $fresh->two_factor_recovery_codes);
        Notification::assertSentTo($fresh, TwoFactorChangedNotification::class);

        $page = $this->get('/securite/deux-facteurs/codes-de-secours')->assertOk();
        $this->assertMatchesRegularExpression('/[A-Z0-9]{5}-[A-Z0-9]{5}/', $page->getContent());
        $this->get('/securite/deux-facteurs/codes-de-secours')->assertRedirect();
    }

    /* ---------- Saisie du code ---------- */

    public function test_un_compte_inscrit_doit_saisir_son_code_puis_entre_dans_nova()
    {
        $user = $this->enrolledNovaUser();
        $this->actingAs($user);

        $this->get('/admin/resources/users')->assertRedirect(route('backend.two-factor.challenge'));

        $this->post('/securite/deux-facteurs/verification', ['code' => '000000'])->assertSessionHasErrors('code');

        $this->post('/securite/deux-facteurs/verification', ['code' => $this->currentCode($user)])
            ->assertRedirect(url('/admin/resources/users'));

        $this->get('/admin')->assertOk();
    }

    public function test_un_code_deja_utilise_est_refuse()
    {
        $user = $this->enrolledNovaUser();
        $code = $this->currentCode($user);
        $service = app(TwoFactor::class);

        $this->assertTrue($service->verifyCode($user, $code));
        $this->assertFalse($service->verifyCode($user, $code));
    }

    public function test_un_code_de_secours_ne_sert_qu_une_fois()
    {
        $user = $this->enrolledNovaUser();
        $this->actingAs($user);

        $this->post('/securite/deux-facteurs/verification', ['recovery_code' => 'aaaaa-bbbbb'])
            ->assertRedirect()->assertSessionHas('two_factor_warning');
        $this->assertCount(1, $user->fresh()->two_factor_recovery_codes);

        $this->assertFalse(app(TwoFactor::class)->useRecoveryCode($user->fresh(), 'AAAAA-BBBBB'));
    }

    public function test_les_essais_sont_limites_a_cinq_par_minute()
    {
        $user = $this->enrolledNovaUser();
        $this->actingAs($user);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/securite/deux-facteurs/verification', ['code' => '000000']);
        }

        $this->post('/securite/deux-facteurs/verification', ['code' => $this->currentCode($user)])
            ->assertSessionHasErrors('code');
        $this->assertStringContainsString('Trop d', session('errors')->first('code'));
    }

    public function test_la_validation_est_liee_au_compte_de_la_session()
    {
        $premier = $this->enrolledNovaUser();
        $second = $this->enrolledNovaUser();

        $this->actingAs($premier);
        $this->post('/securite/deux-facteurs/verification', ['code' => $this->currentCode($premier)]);

        $this->actingAs($second);
        $this->get('/admin')->assertRedirect(route('backend.two-factor.challenge'));
    }

    /* ---------- Appareil de confiance ---------- */

    public function test_l_appareil_de_confiance_evite_le_code_jusqu_au_changement_de_mot_de_passe()
    {
        $user = $this->enrolledNovaUser();
        $this->actingAs($user);

        $response = $this->post('/securite/deux-facteurs/verification', ['code' => $this->currentCode($user), 'trust' => '1']);
        $response->assertCookie(TwoFactor::TRUST_COOKIE);
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === TwoFactor::TRUST_COOKIE);
        $this->assertTrue($cookie->isHttpOnly());
        // Le client de test rechiffre les cookies envoyés : on lui donne la valeur claire.
        $valeur = CookieValuePrefix::remove(Crypt::decryptString($cookie->getValue()));

        // Nouvelle session (reconnexion) avec le cookie : pas de code demandé.
        $this->flushSession();
        $this->actingAs($user)->withCookie(TwoFactor::TRUST_COOKIE, $valeur)
            ->get('/admin')->assertOk();

        // Le mot de passe change : le cookie ne vaut plus rien.
        $user->forceFill(['password' => Hash::make('Nouveau-mot-de-passe-1')])->save();
        $this->flushSession();
        $this->actingAs($user->fresh())->withCookie(TwoFactor::TRUST_COOKIE, $valeur)
            ->get('/admin')->assertRedirect(route('backend.two-factor.challenge'));
    }

    public function test_sans_case_cochee_aucun_cookie_de_confiance()
    {
        $user = $this->enrolledNovaUser();
        $this->actingAs($user);

        $this->post('/securite/deux-facteurs/verification', ['code' => $this->currentCode($user)])
            ->assertCookieMissing(TwoFactor::TRUST_COOKIE);
    }

    /* ---------- Réinitialisation ---------- */

    public function test_la_reinitialisation_invalide_la_session_ouverte_et_previent_le_titulaire()
    {
        $user = $this->enrolledNovaUser();
        $user->forceFill(['username' => uniqid('nova')])->save();
        $this->actingAs($user);
        $this->post('/securite/deux-facteurs/verification', ['code' => $this->currentCode($user)]);
        $this->get('/admin')->assertOk();

        $this->artisan('2fa:reinitialiser', ['username' => $user->username, '--force' => true])->assertExitCode(0);

        $this->assertNull($user->fresh()->two_factor_secret);
        Notification::assertSentTo($user, TwoFactorChangedNotification::class);
        $this->actingAs($user->fresh());
        $this->get('/admin')->assertRedirect(route('backend.two-factor.setup'));
    }

    public function test_le_coupe_circuit_desactive_l_exigence()
    {
        config(['two_factor.nova_enabled' => false]);
        $this->actingAs($this->novaUser());

        $this->get('/admin')->assertOk();
    }

    public function test_le_secret_n_est_pas_serialise_avec_l_utilisateur()
    {
        $array = $this->enrolledNovaUser()->toArray();

        $this->assertArrayNotHasKey('two_factor_secret', $array);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $array);
    }

    /* ---------- Revue appsec : attribution de NOVA ACCES ---------- */

    private function novaRoleId(): string
    {
        return (string) DB::table('roles')->where('name', NovaAccess::ROLE)->value('id');
    }

    public function test_un_admin_ne_peut_pas_cocher_nova_acces_sur_un_role()
    {
        Gate::define('ROLE ASSIGN PERMISSION', fn () => true);
        $role = Role::firstOrCreate(['name' => 'ADMINISTRATEUR']);
        $nova = (string) Permission::where('name', NovaAccess::PERMISSION)->value('id');
        $autre = (string) Permission::firstOrCreate(['name' => 'TEST PERMISSION 2FA'])->id;
        $this->actingAs($this->userWithRoles(['ADMINISTRATEUR']));

        $this->get("/roles/{$role->id}/permissions")->assertOk()->assertDontSee(NovaAccess::PERMISSION);
        $this->post("/roles/{$role->id}/permissions", ['permission_id' => [$nova, $autre]]);

        $ids = DB::table('permission_role')->where('role_id', (string) $role->id)->pluck('permission_id')->map(fn ($id) => (string) $id)->all();
        $this->assertContains($autre, $ids);
        $this->assertNotContains($nova, $ids);
    }

    public function test_l_ecran_des_permissions_ne_retire_pas_nova_acces_au_role_nova()
    {
        Gate::define('ROLE ASSIGN PERMISSION', fn () => true);
        $this->actingAs($this->userWithRoles(['DEVELOPER']));

        $this->post('/roles/' . $this->novaRoleId() . '/permissions', ['permission_id' => []]);

        $this->assertTrue(NovaAccess::allows($this->novaUser()));
    }

    public function test_un_admin_ne_peut_pas_se_donner_le_role_nova_par_un_post_forge()
    {
        Gate::define('USER ASSIGN ROLE', fn () => true);
        $admin = $this->userWithRoles(['ADMINISTRATEUR']);
        $this->actingAs($admin);

        $this->post("/users/{$admin->id}/roles", ['role_id' => [
            (string) Role::firstOrCreate(['name' => 'ADMINISTRATEUR'])->id, $this->novaRoleId(),
        ]]);

        $this->assertFalse(NovaAccess::allows($admin->fresh()));
        $this->get("/users/{$admin->id}/roles")->assertOk()->assertDontSee('value="' . $this->novaRoleId() . '"', false);
    }

    public function test_reenregistrer_les_roles_d_un_compte_nova_lui_garde_nova()
    {
        Gate::define('USER ASSIGN ROLE', fn () => true);
        $cible = $this->novaUser();
        $this->actingAs($this->userWithRoles(['DEVELOPER']));

        $this->post("/users/{$cible->id}/roles", ['role_id' => [(string) Role::firstOrCreate(['name' => 'DELEGUE'])->id]]);

        $noms = $cible->fresh()->roles()->pluck('name')->all();
        $this->assertContains(NovaAccess::ROLE, $noms);
        $this->assertContains('DELEGUE', $noms);
        $this->assertNotContains('DEVELOPER', $noms);
    }

    public function test_la_commande_nova_acces_donne_et_retire_l_acces()
    {
        $user = $this->userWithRoles(['DELEGUE']);
        $user->forceFill(['username' => uniqid('acces')])->save();

        $this->artisan('nova:acces', ['username' => $user->username])->assertExitCode(0);
        $this->assertTrue(NovaAccess::allows($user->fresh()));

        $this->artisan('nova:acces', ['username' => $user->username, '--retirer' => true])->assertExitCode(0);
        $this->assertFalse(NovaAccess::allows($user->fresh()));
    }

    /* ---------- Revue appsec : Telescope ---------- */

    public function test_telescope_ne_garde_ni_le_secret_ni_les_codes_de_secours()
    {
        foreach (['recovery_code', 'two_factor.pending_secret', 'two_factor.new_recovery_codes'] as $cle) {
            $this->assertContains($cle, Telescope::$hiddenRequestParameters);
        }

        $entry = IncomingEntry::make(['uri' => '/securite/deux-facteurs/activation', 'payload' => ['code' => 'x'],
            'response' => ['view' => 'x', 'data' => ['secretLisible' => 'ABCD EFGH']]])->type(EntryType::REQUEST);
        TelescopeServiceProvider::scrubTwoFactorPages($entry);

        $this->assertStringNotContainsString('ABCD', json_encode($entry->content));
    }

    /* ---------- Revue appsec : routes couvertes ---------- */

    public function test_askai_base_de_connaissances_horizon_et_telescope_exigent_le_second_facteur()
    {
        foreach ([['POST', '/askai'], ['POST', '/api/knowledge-base']] as [$m, $uri]) {
            $this->assertContains('two-factor', Route::getRoutes()->match(\Illuminate\Http\Request::create($uri, $m))->middleware(), $uri);
        }
        $this->assertContains('two-factor', config('horizon.middleware'));
        $this->assertContains('two-factor', config('telescope.middleware'));
    }

    public function test_un_developpeur_sans_nova_doit_enregistrer_son_second_facteur_pour_horizon()
    {
        $this->actingAs($this->userWithRoles(['DEVELOPER']));

        $this->get('/horizon/dashboard')->assertRedirect(route('backend.two-factor.setup'));
        $this->get('/securite/deux-facteurs/activation')->assertOk();
    }

    /* ---------- Revue appsec : déconnexion et plafond horaire ---------- */

    public function test_la_deconnexion_efface_la_validation_du_second_facteur()
    {
        $user = $this->enrolledNovaUser();
        $this->actingAs($user);
        $this->post('/securite/deux-facteurs/verification', ['code' => $this->currentCode($user)]);
        $this->assertTrue(session()->has(TwoFactor::SESSION_KEY));

        $this->get('/logout');

        $this->assertFalse(session()->has(TwoFactor::SESSION_KEY));
    }

    public function test_le_plafond_horaire_bloque_et_previent_le_titulaire()
    {
        config(['two_factor.attempts_per_hour' => 3]);
        $user = $this->enrolledNovaUser();
        $this->actingAs($user);

        for ($i = 0; $i < 3; $i++) {
            $this->post('/securite/deux-facteurs/verification', ['code' => '000000']);
        }
        Notification::assertSentTo($user, TwoFactorChangedNotification::class);

        $this->post('/securite/deux-facteurs/verification', ['code' => $this->currentCode($user)])
            ->assertSessionHasErrors('code');
        $this->assertFalse(session()->has(TwoFactor::SESSION_KEY));
    }

    /* ---------- Contre-revue appsec : noms réservés et gardes Livewire ---------- */

    private function permissionNova(): Permission
    {
        return Permission::where('name', NovaAccess::PERMISSION)->firstOrFail();
    }

    public function test_une_permission_ne_peut_pas_etre_renommee_en_nova_acces()
    {
        Gate::define('PERMISSION EDITION', fn () => true);
        $this->actingAs($this->userWithRoles(['ADMINISTRATEUR']));
        $autre = Permission::firstOrCreate(['name' => 'TEST RENOMMAGE 2FA']);

        Livewire::test(\App\Http\Livewire\Permission\EditPermission::class, ['permission' => $autre])
            ->set('permission.name', 'nova acces ')
            ->call('update')
            ->assertHasErrors('permission.name');

        $this->assertSame('TEST RENOMMAGE 2FA', $autre->fresh()->name);
    }

    public function test_la_permission_nova_acces_et_le_role_nova_ne_s_ouvrent_pas_en_modification()
    {
        Gate::define('PERMISSION EDITION', fn () => true);
        Gate::define('ROLE EDITION', fn () => true);
        $this->actingAs($this->userWithRoles(['ADMINISTRATEUR']));

        Livewire::test(\App\Http\Livewire\Permission\EditPermission::class, ['permission' => $this->permissionNova()])
            ->assertForbidden();
        Livewire::test(\App\Http\Livewire\Role\EditRole::class, ['role' => Role::where('name', NovaAccess::ROLE)->first()])
            ->assertForbidden();

        $this->assertTrue(NovaAccess::allows($this->novaUser()));
    }

    public function test_un_role_ne_peut_pas_etre_cree_ou_renomme_en_nova()
    {
        Gate::define('ROLE AJOUT', fn () => true);
        Gate::define('ROLE EDITION', fn () => true);
        $this->actingAs($this->userWithRoles(['ADMINISTRATEUR']));

        Livewire::test(\App\Http\Livewire\Role\CreateRole::class)
            ->set('role.name', 'NOVA')->call('save')->assertHasErrors('role.name');

        $role = Role::firstOrCreate(['name' => 'TEST ROLE 2FA']);
        Livewire::test(\App\Http\Livewire\Role\EditRole::class, ['role' => $role])
            ->set('role.name', 'Nova')->call('update')->assertHasErrors('role.name');
        $this->assertSame('TEST ROLE 2FA', $role->fresh()->name);
    }

    public function test_les_composants_de_roles_et_permissions_exigent_leur_permission()
    {
        $this->actingAs($this->userWithRoles(['DELEGUE']));
        $role = Role::firstOrCreate(['name' => 'TEST ROLE 2FA']);
        $permission = Permission::firstOrCreate(['name' => 'TEST RENOMMAGE 2FA']);

        Livewire::test(\App\Http\Livewire\Role\EditRole::class, ['role' => $role])->assertForbidden();
        Livewire::test(\App\Http\Livewire\Role\CreateRole::class)->assertForbidden();
        Livewire::test(\App\Http\Livewire\Permission\EditPermission::class, ['permission' => $permission])->assertForbidden();
        Livewire::test(\App\Http\Livewire\Permission\CreatePermission::class)->assertForbidden();
    }

    public function test_la_suppression_en_masse_exige_sa_permission_et_epargne_nova()
    {
        $this->actingAs($this->userWithRoles(['DELEGUE']));
        $role = Role::firstOrCreate(['name' => 'TEST ROLE 2FA']);

        Livewire::test(\App\Http\Livewire\Role\RoleTable::class)
            ->set('selected', [(string) $role->id])
            ->call('destroySelected')
            ->assertForbidden();
        $this->assertNotNull($role->fresh());

        Gate::define('ROLE SUPPRESSION', fn () => true);
        Livewire::test(\App\Http\Livewire\Role\RoleTable::class)
            ->set('selected', [$this->novaRoleId()])
            ->call('destroySelected');
        $this->assertNotNull(Role::where('name', NovaAccess::ROLE)->first());
    }
}
