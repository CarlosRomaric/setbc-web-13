<?php

namespace Tests\Feature\Sealed;

use App\Http\Livewire\Sealeds\FormatManager;
use App\Http\Livewire\Sealeds\EditSealedFormat;
use App\Http\Livewire\Sealeds\DeleteSealedFormat;
use App\Http\Controllers\API\SealedArchiveController;
use App\Models\Agribusiness;
use App\Models\AgribusinessDelegationMapping;
use App\Models\Delegation;
use App\Models\Role;
use App\Models\SealedFormat;
use App\Models\SealedFormatAuthorization;
use App\Models\User;
use App\Services\Sealed\SealedFormatPolicy;
use App\Services\Sealed\SealedFormatRegistry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

class SealedFormatManagerTest extends TestCase
{
    use DatabaseTransactions;

    private function manager(string $component = FormatManager::class, array $arguments = [])
    {
        $user = User::factory()->create();
        Gate::define('manageSealedFormats', fn ($actor) => (string) $actor->id === (string) $user->id);

        return Livewire::actingAs($user)->test($component, $arguments);
    }

    private function newRule()
    {
        return $this->manager(EditSealedFormat::class)
            ->set('name', 'Année et pays')
            ->set('regex', '^2701[0-9]{7}$')
            ->set('length', 11);
    }

    public function test_un_compte_non_habilite_ne_peut_pas_ouvrir_lecran(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('backend.sealeds.formats'))->assertForbidden();
        Livewire::actingAs($user)->test(FormatManager::class)->assertForbidden();
        Livewire::actingAs($user)->test(EditSealedFormat::class)->assertForbidden();
        Livewire::actingAs($user)->test(DeleteSealedFormat::class, ['code' => 'order_year_country_sequence'])->assertForbidden();
    }

    /** @dataProvider rolesHabilites */
    public function test_les_roles_habilites_voient_le_menu_et_ouvrent_lecran(string $roleName): void
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['name' => $roleName]);
        $user->roles()->attach($role->id);

        $this->assertTrue(Gate::forUser($user)->allows('manageSealedFormats'));
        $this->assertSame($roleName === 'DEVELOPER', Gate::forUser($user)->allows('viewDeveloper'));
        $this->actingAs($user)->get(route('backend.sealeds.formats'))->assertOk()
            ->assertSee(route('backend.sealeds.formats'), false);
        Livewire::actingAs($user)->test(FormatManager::class)->assertSee('Règles disponibles');
        Livewire::actingAs($user)->test(EditSealedFormat::class)->assertSee('Ajouter une règle');
    }

    public function rolesHabilites(): array
    {
        return [['DEVELOPER'], ['ADMINISTRATEUR']];
    }

    public function test_une_delegation_ne_recoit_pas_le_droit_de_gerer_les_regex(): void
    {
        $user = User::factory()->create();
        $role = Role::firstOrCreate(['name' => 'DELEGATION']);
        $user->roles()->attach($role->id);
        $this->assertFalse(Gate::forUser($user)->allows('manageSealedFormats'));
        $this->actingAs($user)->get(route('backend.sealeds.formats'))->assertForbidden();
    }

    public function test_enregistrement_de_la_regex_et_des_seules_cooperatives_selectionnees(): void
    {
        $allowed = Agribusiness::factory()->forDelegation(Delegation::factory()->create())->create();
        $other = Agribusiness::factory()->create();
        app(SealedFormatRegistry::class)->definitions();
        $this->newRule()->set('cooperativeIds', [(string) $allowed->id])->call('save')->assertHasNoErrors();

        $format = SealedFormat::where('name', 'Année et pays')->firstOrFail();
        $this->assertSame('^2701[0-9]{7}$', $format->regex);
        $this->assertDatabaseHas('sealed_format_authorizations', ['format' => $format->code, 'agribusiness_id' => $allowed->id]);
        $this->assertDatabaseMissing('sealed_format_authorizations', ['format' => $format->code, 'agribusiness_id' => $other->id]);
        $this->assertTrue(app(SealedFormatPolicy::class)->enabled($allowed->fresh(), '27010000001'));
        $this->assertTrue(app(SealedFormatPolicy::class)->enabled($allowed->fresh(), '27019999999'));
        $this->assertFalse(app(SealedFormatPolicy::class)->enabled($other->fresh(), '27010000001'));

        AgribusinessDelegationMapping::create([
            'agribusiness_reference' => $allowed->reference, 'delegation_group' => 'TEST',
        ]);
        $user = User::factory()->coop($allowed)->create();
        $request = Request::create('/api/v1/scelles-series/infos', 'GET');
        $request->setUserResolver(fn () => $user);
        $data = (new SealedArchiveController())->infos($request)->getData(true);
        $this->assertSame($format->regex, $data['regex']);
        $this->assertArrayHasKey($format->code, $data['sealed_formats']);
    }

    public function test_une_regle_pour_toutes_les_cooperatives_sapplique_sans_habilitation(): void
    {
        $coop = Agribusiness::factory()->create();
        $this->newRule()->set('appliesToAll', true)->call('save')->assertHasNoErrors();
        $format = SealedFormat::where('name', 'Année et pays')->firstOrFail();
        $this->assertTrue($format->applies_to_all);
        $this->assertDatabaseMissing('sealed_format_authorizations', ['format' => $format->code]);

        // Une coopérative créée après la règle en profite aussi.
        $later = Agribusiness::factory()->create();
        app(SealedFormatRegistry::class)->forget();
        foreach ([$coop, $later] as $agribusiness) {
            $this->assertTrue(app(SealedFormatPolicy::class)->enabled($agribusiness->fresh(), '27010000001'));
            $this->assertArrayNotHasKey('all', app(SealedFormatPolicy::class)->allowedFormats($agribusiness->fresh())[$format->code]);
        }
        $this->assertFalse(app(SealedFormatPolicy::class)->enabled($coop->fresh(), '28010000001'));

        $this->manager()->assertSee('Toutes');
    }

    public function test_decocher_toutes_revient_aux_cooperatives_selectionnees(): void
    {
        $selected = Agribusiness::factory()->create();
        $other = Agribusiness::factory()->create();
        $this->newRule()->set('appliesToAll', true)->set('cooperativeIds', [(string) $selected->id])->call('save')->assertHasNoErrors();
        $format = SealedFormat::where('name', 'Année et pays')->firstOrFail();

        $this->manager(EditSealedFormat::class, ['code' => $format->code])
            ->assertSet('appliesToAll', true)
            ->set('appliesToAll', false)->call('save')->assertHasNoErrors();

        app(SealedFormatRegistry::class)->forget();
        $this->assertFalse($format->fresh()->applies_to_all);
        $this->assertTrue(app(SealedFormatPolicy::class)->enabled($selected->fresh(), '27010000001'));
        $this->assertFalse(app(SealedFormatPolicy::class)->enabled($other->fresh(), '27010000001'));
    }

    public function test_une_regle_globale_supprimee_nouvre_plus_rien(): void
    {
        $coop = Agribusiness::factory()->create();
        $this->newRule()->set('appliesToAll', true)->call('save')->assertHasNoErrors();
        $format = SealedFormat::where('name', 'Année et pays')->firstOrFail();

        $this->manager(DeleteSealedFormat::class, ['code' => $format->code])->call('delete');
        app(SealedFormatRegistry::class)->forget();
        $this->assertFalse(app(SealedFormatPolicy::class)->enabled($coop->fresh(), '27010000001'));
    }

    public function test_une_regex_invalide_ne_cree_pas_de_regle(): void
    {
        $this->newRule()->set('regex', '^([0-9]$')->call('save')->assertHasErrors('regex');
        $this->assertDatabaseMissing('sealed_formats', ['name' => 'Année et pays']);
    }

    public function test_le_formulaire_enregistre_une_regex_sans_plage_ni_prefixe(): void
    {
        $this->newRule()->call('save')->assertHasNoErrors();
        $format = SealedFormat::where('name', 'Année et pays')->firstOrFail();
        $this->assertSame(['length' => 11, 'regex' => '^2701[0-9]{7}$'], $format->definition());
        $this->assertTrue(SealedFormatPolicy::matches('27019999999', $format->definition()));
    }

    public function test_la_selection_dune_cooperative_inconnue_est_refusee(): void
    {
        $this->newRule()->set('cooperativeIds', ['00000000-0000-0000-0000-000000000000'])
            ->call('save')->assertHasErrors('cooperativeIds');
        $this->assertDatabaseMissing('sealed_formats', ['name' => 'Année et pays']);
    }

    public function test_modifier_les_habilitations_ne_touche_pas_les_autres_regles(): void
    {
        $coop = Agribusiness::factory()->create();
        $this->newRule()->set('cooperativeIds', [(string) $coop->id])->call('save')->assertHasNoErrors();
        $format = SealedFormat::where('name', 'Année et pays')->firstOrFail();
        SealedFormatAuthorization::create(['format' => 'order_year_country_sequence', 'agribusiness_id' => $coop->id]);

        $this->manager(EditSealedFormat::class, ['code' => $format->code])->set('cooperativeIds', [])->call('save')->assertHasNoErrors();
        $this->assertDatabaseMissing('sealed_format_authorizations', ['format' => $format->code, 'agribusiness_id' => $coop->id]);
        $this->assertDatabaseHas('sealed_format_authorizations', ['format' => 'order_year_country_sequence', 'agribusiness_id' => $coop->id]);
    }

    public function test_la_longueur_historique_ne_peut_pas_etre_redefinie(): void
    {
        $this->newRule()->set('length', 14)->call('save')->assertHasErrors('length');
    }

    public function test_la_longueur_dune_regle_existante_ne_peut_pas_changer(): void
    {
        $this->newRule()->call('save')->assertHasNoErrors();
        $format = SealedFormat::where('name', 'Année et pays')->firstOrFail();
        $this->manager(EditSealedFormat::class, ['code' => $format->code])
            ->set('length', 12)->set('regex', '^2701[0-9]{8}$')
            ->call('save')->assertHasErrors('length');
        $this->assertSame(11, $format->fresh()->length);
    }

    public function test_supprimer_une_regle_retire_ses_habilitations_et_reserve_son_format(): void
    {
        $coop = Agribusiness::factory()->create();
        $this->newRule()->set('cooperativeIds', [(string) $coop->id])->call('save')->assertHasNoErrors();
        $format = SealedFormat::where('name', 'Année et pays')->firstOrFail();
        $loadedCoop = $coop->fresh();
        $this->assertTrue(app(SealedFormatPolicy::class)->enabled($loadedCoop, '27010000001'));

        $modal = $this->manager(DeleteSealedFormat::class, ['code' => $format->code]);
        $this->assertTrue($format->fresh()->is_active);
        $modal->call('delete')->assertEmitted('sealedFormatsUpdated');

        $this->assertFalse($format->fresh()->is_active);
        $this->assertDatabaseMissing('sealed_format_authorizations', ['format' => $format->code]);
        $this->assertTrue(SealedFormatPolicy::isNewFormat('27010000001'));
        $this->assertFalse(app(SealedFormatPolicy::class)->enabled($loadedCoop, '27010000001'));
        $this->manager()->assertDontSee('Année et pays');
    }

    public function test_supprimer_la_regle_initiale_ne_reactive_pas_sa_configuration(): void
    {
        $coop = Agribusiness::factory()->create();
        $code = 'order_year_country_sequence';
        SealedFormatAuthorization::create(['format' => $code, 'agribusiness_id' => $coop->id]);
        app(SealedFormatRegistry::class)->definitions();

        $this->manager(DeleteSealedFormat::class, ['code' => $code])->call('delete');
        // Même une habilitation réintroduite par un autre outil ne réactive pas la règle.
        SealedFormatAuthorization::create(['format' => $code, 'agribusiness_id' => $coop->id]);
        $this->assertFalse(SealedFormatPolicy::definitions()[$code]['active']);
        $this->assertTrue(SealedFormatPolicy::isNewFormat('25010000001'));
        $this->assertFalse(app(SealedFormatPolicy::class)->enabled($coop->fresh(), '25010000001'));
    }

    public function test_rechercher_une_regle_filtre_le_tableau(): void
    {
        $this->newRule()->call('save');
        $this->manager()->set('search', 'Année et pays')->assertSee('^2701[0-9]{7}$');
        $this->manager()->set('search', '^2701[0-9]{7}$')->assertSee('Année et pays');
        $this->manager()->set('search', 'aucune-regle-ne-porte-ce-nom')->assertSee('Aucune règle trouvée');
    }
}
