<?php

namespace Tests\Feature\Auth;

use App\Models\Agribusiness;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Test de caractérisation de Admin\LoginController::login().
 *
 * Fige le comportement ACTUEL avant extraction vers des services (T6).
 * Certains cas figent volontairement des BUGS : ils sont marqués « BUG figé »
 * et devront basculer au rouge le jour où on les corrigera (tranche T6.5).
 */
class LoginTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'secret123';

    private function makeUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'password' => Hash::make(self::PASSWORD),
            'is_active' => 1,
            'first_activation' => 0,
        ], $attributes));
    }

    /** Rôles = pivot maison role_user (pas Spatie). */
    private function giveRole(User $user, string $roleName): void
    {
        $role = Role::firstOrCreate(['name' => $roleName]);

        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function attemptLogin(string $login, string $password = self::PASSWORD)
    {
        return $this->post(route('backend.auth.login'), [
            'login' => $login,
            'password' => $password,
        ]);
    }

    /**
     * assertAuthenticatedAs() est inutilisable ici : les id sont des UUID et la
     * comparaison stricte oppose un LazyUuidFromString à une chaîne.
     */
    private function assertLoggedInAs(User $user): void
    {
        $this->assertAuthenticated();
        $this->assertSame((string) $user->id, (string) auth()->id());
    }

    public function test_connexion_reussie_redirige_vers_le_dashboard(): void
    {
        $user = $this->makeUser();

        $this->attemptLogin($user->username)
            ->assertRedirect(route('backend.dashboard'));

        $this->assertLoggedInAs($user);
    }

    /**
     * Le champ « login » est polymorphe (CredentialsTrait) : numérique => phone,
     * email valide => email, sinon => username.
     */
    public function test_le_login_accepte_indifferemment_username_email_ou_telephone(): void
    {
        $user = $this->makeUser();

        $this->attemptLogin($user->email)->assertRedirect(route('backend.dashboard'));
        $this->assertLoggedInAs($user);
        auth()->logout();

        $this->attemptLogin($user->phone)->assertRedirect(route('backend.dashboard'));
        $this->assertLoggedInAs($user);
    }

    /**
     * first_activation est évalué AVANT toute règle de blocage : un utilisateur
     * en première activation est envoyé au changement de mot de passe même si
     * son compte est par ailleurs désactivé.
     */
    public function test_premiere_activation_redirige_vers_le_changement_de_mot_de_passe(): void
    {
        $user = $this->makeUser(['first_activation' => 1, 'is_active' => 0]);

        $this->attemptLogin($user->username)
            ->assertRedirect(route('backend.auth.changePassword'));

        $this->assertLoggedInAs($user);
    }

    public function test_cooperative_desactivee_refuse_la_connexion(): void
    {
        $coop = Agribusiness::factory()->create(['status' => 0]);
        $user = $this->makeUser(['agribusiness_id' => $coop->id]);

        $this->attemptLogin($user->username)
            ->assertSessionHas('status', 'error')
            ->assertSessionHas('message', 'Bonjour, votre société est en attente de codification. Votre accès à la plateforme sera rétabli prochainement. Pour toute information, veuillez contacter le Conseil du Café-Cacao.');

        $this->assertGuest();
    }

    public function test_compte_desactive_refuse_la_connexion(): void
    {
        $user = $this->makeUser(['is_active' => 0]);

        $this->attemptLogin($user->username)
            ->assertSessionHas('status', 'error')
            ->assertSessionHas('message', 'Votre compte a été désactivé,  merci de vous renseigner auprès de votre coopérative');

        $this->assertGuest();
    }

    /**
     * Les rôles de terrain passent par l'application mobile : ils sont déconnectés
     * et renvoyés au formulaire avec le motif du refus.
     *
     * (Corrige le bug du accessDenied() appelé sans return, qui jetait cette réponse
     * et redirigeait quand même vers le dashboard.)
     *
     * @dataProvider rolesInterdits
     */
    public function test_role_interdit_est_deconnecte_et_renvoye_au_formulaire(string $role): void
    {
        $user = $this->makeUser();
        $this->giveRole($user, $role);

        $response = $this->attemptLogin($user->username);

        $this->assertGuest();

        $response->assertSessionHas('status', 'error');
        $response->assertSessionHas('message', 'Echec de connexion, vous n\'êtes pas autoriser à vous connecter à cet espace.');

        // Retour au formulaire, et surtout PAS vers le dashboard.
        $response->assertRedirect('/');
    }

    public function rolesInterdits(): array
    {
        return [
            'delegue' => ['DELEGUE'],
            'pisteur' => ['PISTEUR'],
            'partenaire' => ['PARTNER'],
        ];
    }

    /**
     * Pentest V15 : le message ne dit plus combien d'essais il reste — c'était
     * renseigner l'attaquant sur l'état de la limitation.
     */
    public function test_identifiants_invalides_n_annoncent_pas_les_tentatives_restantes(): void
    {
        $user = $this->makeUser();

        $this->attemptLogin($user->username, 'mauvais-mot-de-passe')
            ->assertSessionHas('status', 'error');

        $this->assertGuest();
        $this->assertStringContainsString('Echec de connexion', session('message'));
        $this->assertStringNotContainsString('tentative', session('message'));
    }

    public function test_le_mot_de_passe_n_est_pas_renvoye_en_session(): void
    {
        $user = $this->makeUser();

        $this->attemptLogin($user->username, 'mauvais-mot-de-passe')
            ->assertSessionHasInput('login', $user->username)
            ->assertSessionMissing('_old_input.password');
    }

    public function test_blocage_apres_cinq_tentatives_echouees(): void
    {
        $user = $this->makeUser();

        for ($i = 0; $i < 5; $i++) {
            $this->attemptLogin($user->username, 'mauvais-mot-de-passe');
        }

        // La 6e déclenche le lockout (ValidationException sur la clé « throttle »).
        $this->attemptLogin($user->username, 'mauvais-mot-de-passe')
            ->assertSessionHasErrors('throttle');
    }

    /**
     * Le compteur de tentatives est propre à chaque identifiant.
     *
     * (Corrige le bug de throttleKey() : getUsername() renvoyait la VALEUR du champ
     * login au lieu de son NOM, la clé se réduisait à '|<ip>' et les échecs de tous
     * les comptes d'une même IP s'additionnaient — un attaquant pouvait bloquer
     * n'importe qui en épuisant le quota depuis son propre compte.)
     */
    public function test_le_compteur_de_tentatives_est_propre_a_chaque_utilisateur(): void
    {
        $victime = $this->makeUser();
        $autre = $this->makeUser();

        // 5 échecs sur un PREMIER compte, jusqu'à épuisement de son quota...
        for ($i = 0; $i < 5; $i++) {
            $this->attemptLogin($autre->username, 'mauvais-mot-de-passe');
        }

        // ...ne bloquent PAS un second compte, qui se connecte normalement.
        $this->attemptLogin($victime->username)
            ->assertRedirect(route('backend.dashboard'));

        $this->assertLoggedInAs($victime);
    }

    public function test_une_connexion_reussie_remet_le_compteur_a_zero(): void
    {
        $user = $this->makeUser();

        for ($i = 0; $i < 4; $i++) {
            $this->attemptLogin($user->username, 'mauvais-mot-de-passe');
        }

        $this->attemptLogin($user->username)->assertRedirect(route('backend.dashboard'));
        auth()->logout();

        // Compteur purgé : 5 nouveaux échecs passent sans blocage.
        for ($i = 0; $i < 5; $i++) {
            $this->attemptLogin($user->username, 'mauvais-mot-de-passe')->assertSessionDoesntHaveErrors('throttle');
        }
    }

    /**
     * Pentest V3 : changer d'identifiant ne suffit plus. Au-delà de 30 échecs
     * depuis une même IP en 15 minutes, tous comptes confondus, la connexion
     * est refusée — même avec le bon mot de passe.
     */
    public function test_trente_echecs_depuis_une_ip_bloquent_tous_les_comptes(): void
    {
        $victime = $this->makeUser();

        for ($i = 0; $i < 30; $i++) {
            // Un identifiant différent à chaque fois : la limite par compte ne joue pas.
            $this->attemptLogin('inconnu' . $i, 'mauvais-mot-de-passe')->assertSessionDoesntHaveErrors('throttle');
        }

        $this->attemptLogin($victime->username)->assertSessionHasErrors('throttle');
        $this->assertGuest();
    }

    /**
     * Revue appsec du lot 2 : « /logi%6E » arrive sur la même route que /login.
     * La clé du compteur ne doit pas dépendre de l'URL écrite par le client.
     */
    public function test_l_url_encodee_partage_le_meme_compteur_par_ip(): void
    {
        $victime = $this->makeUser();

        for ($i = 0; $i < 30; $i++) {
            $uri = $i % 2 ? '/logi%6E' : '/l%6Fgin';
            $this->post($uri, ['login' => 'inconnu' . $i, 'password' => 'mauvais-mot-de-passe'])
                ->assertSessionDoesntHaveErrors('throttle');
        }

        $this->attemptLogin($victime->username)->assertSessionHasErrors('throttle');
    }

    public function test_les_connexions_reussies_ne_comptent_pas_dans_la_limite_par_ip(): void
    {
        $users = [];
        for ($i = 0; $i < 3; $i++) {
            $users[] = $this->makeUser();
        }

        for ($i = 0; $i < 40; $i++) {
            $this->attemptLogin($users[$i % 3]->username)->assertRedirect(route('backend.dashboard'));
            auth()->logout();
        }
    }
}
