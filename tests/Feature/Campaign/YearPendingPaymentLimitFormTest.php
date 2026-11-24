<?php

namespace Tests\Feature\Campaign;

use App\Http\Livewire\Year\CreateYear;
use App\Http\Livewire\Year\EditYear;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\Support\GrantsPermissions;
use Tests\TestCase;

/**
 * La limite de paiements en attente se saisit dans les formulaires de
 * campagne (création et modification). Vide = pas de limite.
 * Livewire 2 n'enregistre une propriété du modèle que si elle a une règle :
 * ces tests gardent cette règle en place.
 */
class YearPendingPaymentLimitFormTest extends TestCase
{
    use DatabaseTransactions;
    use GrantsPermissions;

    /** Un gestionnaire des campagnes : création et modification autorisées. */
    private function gestionnaire(): User
    {
        $user = $this->userWithRole('QA GESTION CAMPAGNES');
        $this->grantPermission($user, 'CAMPAGNE AJOUT');
        $this->grantPermission($user, 'CAMPAGNE EDITION');

        return $user;
    }

    /** Une campagne qui passe toutes les règles de la modale de modification. */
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
        ], $attributs));
    }

    /**
     * On ne va pas jusqu'à l'INSERT : le formulaire de création ne lie pas
     * `year.name` (règle commentée), et l'insertion échoue sur MySQL strict
     * indépendamment de ce champ. On vérifie la liaison et la validation.
     */
    public function test_la_creation_part_sans_limite_et_valide_la_saisie(): void
    {
        $this->actingAs($this->gestionnaire());

        Livewire::test(CreateYear::class)
            ->assertSet('year.pending_payments_limit', null)
            ->set('year.pending_payments_limit', 10)
            ->assertSet('year.pending_payments_limit', 10)
            ->call('save')
            ->assertHasNoErrors('year.pending_payments_limit');

        Livewire::test(CreateYear::class)
            ->set('year.pending_payments_limit', -3)
            ->call('save')
            ->assertHasErrors(['year.pending_payments_limit' => 'min']);
    }

    public function test_la_modification_refuse_une_limite_negative(): void
    {
        $this->actingAs($this->gestionnaire());

        Livewire::test(EditYear::class, ['year' => $this->campagne()])
            ->set('year.pending_payments_limit', -1)
            ->call('update')
            ->assertHasErrors(['year.pending_payments_limit' => 'min']);
    }

    public function test_la_modification_enregistre_une_limite(): void
    {
        $this->actingAs($this->gestionnaire());
        $year = $this->campagne();

        Livewire::test(EditYear::class, ['year' => $year])
            ->set('year.pending_payments_limit', 10)
            ->call('denied')
            ->assertHasNoErrors();

        $this->assertSame(10, (int) $year->fresh()->pending_payments_limit);
    }

    /**
     * Vider le champ retire la limite : NULL en base, et surtout pas 0, que
     * SQL Server tirerait de la chaîne vide et qui bloquerait tout le terrain.
     */
    public function test_vider_le_champ_retire_la_limite(): void
    {
        $this->actingAs($this->gestionnaire());
        $year = $this->campagne(['pending_payments_limit' => 10]);

        Livewire::test(EditYear::class, ['year' => $year])
            ->set('year.pending_payments_limit', '')
            ->call('denied')
            ->assertHasNoErrors();

        $this->assertNull($year->fresh()->pending_payments_limit);
    }

    public function test_zero_est_une_limite_valide(): void
    {
        $this->actingAs($this->gestionnaire());
        $year = $this->campagne();

        Livewire::test(EditYear::class, ['year' => $year])
            ->set('year.pending_payments_limit', 0)
            ->call('denied')
            ->assertHasNoErrors();

        $this->assertSame(0, (int) $year->fresh()->pending_payments_limit);
        $this->assertNotNull($year->fresh()->pending_payments_limit);
    }
}
