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
 * Le nombre de paiements en attente se saisit dans les formulaires de
 * campagne (création et modification). Livewire 2 n'enregistre une propriété
 * du modèle que si elle a une règle : ces tests gardent cette règle en place.
 */
class YearPendingPaymentsFormTest extends TestCase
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

    /**
     * On ne va pas jusqu'à l'INSERT : le formulaire de création ne lie pas
     * `year.name` (règle commentée), et l'insertion échoue sur MySQL strict
     * indépendamment de ce champ. On vérifie la liaison et la validation.
     */
    public function test_la_creation_lie_et_valide_le_nombre_de_paiements_en_attente(): void
    {
        $this->actingAs($this->gestionnaire());

        Livewire::test(CreateYear::class)
            ->assertSet('year.pending_payments_count', 0)
            ->set('year.pending_payments_count', 42)
            ->assertSet('year.pending_payments_count', 42)
            ->call('save')
            ->assertHasNoErrors('year.pending_payments_count');

        Livewire::test(CreateYear::class)
            ->set('year.pending_payments_count', -3)
            ->call('save')
            ->assertHasErrors(['year.pending_payments_count' => 'min']);
    }

    public function test_la_modification_refuse_un_nombre_negatif(): void
    {
        $this->actingAs($this->gestionnaire());
        $year = Year::factory()->create();

        Livewire::test(EditYear::class, ['year' => $year])
            ->set('year.pending_payments_count', -1)
            ->call('update')
            ->assertHasErrors(['year.pending_payments_count' => 'min']);
    }

    public function test_la_modification_accepte_un_nombre_positif(): void
    {
        $this->actingAs($this->gestionnaire());
        $year = Year::factory()->create(['name' => 'Campagne test', 'year_start_at' => now()->toDateString(), 'year_end_at' => now()->addMonths(6)->toDateString()]);

        Livewire::test(EditYear::class, ['year' => $year])
            ->set('year.pending_payments_count', 8)
            ->call('update')
            ->assertHasNoErrors('year.pending_payments_count');
    }
}
