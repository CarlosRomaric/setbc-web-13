<?php

namespace Tests\Feature\Campaign;

use App\Http\Livewire\Year\CreateYear;
use App\Http\Livewire\Year\EditYear;
use App\Http\Livewire\Year\ShowYear;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Support\GrantsPermissions;
use Tests\TestCase;

/**
 * ============================================================================
 *  LES MODALES DE CAMPAGNE VÉRIFIENT ELLES-MÊMES LES DROITS
 * ============================================================================
 *
 * Anomalie A1 (recette locale du 2026-11-24) : un compte sans aucune
 * permission ouvrait la modale de modification par
 *   Livewire.emit('openModal', 'year.edit-year', {year: …})
 * et changeait le nombre de paiements en attente, le prix bord champ et le
 * pourcentage payé en monnaie électronique. Le bouton « Modifier » était
 * masqué, mais rien d'autre ne protégeait.
 *
 * Anomalie A2 : la modale refusait d'enregistrer toute campagne dont
 * years.year vaut une année seule (« 2027 »), le format des campagnes créées
 * dans Nova depuis 2025.
 */
class YearModalsSecurityTest extends TestCase
{
    use DatabaseTransactions;
    use GrantsPermissions;

    private function campagne(array $attributs = []): Year
    {
        return Year::factory()->create(array_merge([
            'name' => 'Campagne principale 2026-2027',
            'year' => '2027',
            'year_start_at' => '2026-09-01',
            'year_end_at' => '2027-08-31',
            'price' => 1200,
            'push_percent' => 10,
            'max_weight' => 1000,
            'min_weight' => 1,
            'pending_payments_count' => 0,
        ], $attributs));
    }

    private function editeur(): User
    {
        $user = $this->userWithRole('QA EDITION CAMPAGNES');
        $this->grantPermission($user, 'CAMPAGNE EDITION');

        return $user;
    }

    // ------------------------------------------------------------------------
    // A1 — DROITS
    // ------------------------------------------------------------------------

    public function test_un_compte_sans_droit_ne_peut_pas_ouvrir_la_modification(): void
    {
        $this->actingAs($this->userWithRole('QA SANS DROIT'));

        Livewire::test(EditYear::class, ['year' => $this->campagne()])
            ->assertForbidden();
    }

    public function test_un_compte_sans_droit_ne_peut_pas_ouvrir_la_creation(): void
    {
        $this->actingAs($this->userWithRole('QA SANS DROIT'));

        Livewire::test(CreateYear::class)->assertForbidden();
    }

    public function test_un_compte_sans_droit_ne_peut_pas_ouvrir_la_fiche(): void
    {
        $this->actingAs($this->userWithRole('QA SANS DROIT'));

        Livewire::test(ShowYear::class, ['year' => $this->campagne()])
            ->assertForbidden();
    }

    /**
     * La permission de LISTE ne suffit pas pour modifier : c'est EDITION qui
     * est exigée. Ce test fixe la frontière entre les deux.
     */
    public function test_la_permission_liste_ne_suffit_pas_pour_modifier(): void
    {
        $user = $this->userWithRole('QA LECTURE CAMPAGNES');
        $this->grantPermission($user, 'CAMPAGNE LISTE');
        $this->actingAs($user);

        Livewire::test(EditYear::class, ['year' => $this->campagne()])
            ->assertForbidden();
    }

    /**
     * « Oui » (denied) est une méthode publique : appelée directement, elle
     * ne doit pas sauter la validation qui se trouve dans update().
     */
    public function test_la_confirmation_appelee_directement_revalide_la_saisie(): void
    {
        $this->actingAs($this->editeur());
        $campagne = $this->campagne();

        Livewire::test(EditYear::class, ['year' => $campagne])
            ->set('year.pending_payments_count', -7)
            ->call('denied')
            ->assertHasErrors(['year.pending_payments_count' => 'min']);

        $this->assertSame(0, (int) $campagne->fresh()->pending_payments_count);
    }

    public function test_l_enregistrement_n_est_pas_appelable_depuis_le_navigateur(): void
    {
        $this->actingAs($this->editeur());

        $this->assertFalse(
            (new \ReflectionMethod(EditYear::class, 'save'))->isPublic(),
            'EditYear::save() doit rester non publique : sinon elle saute droit et validation.'
        );
    }

    // ------------------------------------------------------------------------
    // A2 — FORMAT DE years.year
    // ------------------------------------------------------------------------

    public function test_une_campagne_avec_une_annee_seule_s_enregistre(): void
    {
        $this->actingAs($this->editeur());
        $campagne = $this->campagne(['year' => '2027']);

        Livewire::test(EditYear::class, ['year' => $campagne])
            ->set('year.pending_payments_count', 7)
            ->call('denied')
            ->assertHasNoErrors();

        $campagne->refresh();
        $this->assertSame(7, (int) $campagne->pending_payments_count);
        $this->assertSame('2027', (string) $campagne->year, 'Le format stocké ne doit pas être réécrit.');
    }

    public function test_une_campagne_avec_une_date_complete_s_enregistre(): void
    {
        $this->actingAs($this->editeur());
        $campagne = $this->campagne(['year' => '2024-10-01']);

        Livewire::test(EditYear::class, ['year' => $campagne])
            ->set('year.pending_payments_count', 3)
            ->call('denied')
            ->assertHasNoErrors();

        $this->assertSame(3, (int) $campagne->fresh()->pending_payments_count);
    }

    /** @dataProvider anneesInvalides */
    public function test_une_annee_invalide_est_refusee(string $valeur): void
    {
        $this->actingAs($this->editeur());

        Livewire::test(EditYear::class, ['year' => $this->campagne()])
            ->set('year.year', $valeur)
            ->call('update')
            ->assertHasErrors(['year.year' => 'regex']);
    }

    public function anneesInvalides(): array
    {
        return [
            'texte' => ['deux mille'],
            'trois chiffres' => ['202'],
            'mois 13' => ['2027-13-01'],
            'format français' => ['01/09/2026'],
        ];
    }
}
