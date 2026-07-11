<?php

namespace Tests\Feature;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\Sealed;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Valide que les factories des entités cœur persistent correctement sur
 * setbc_testing (schéma, clés UUID, relations). Sert de garde-fou : si une
 * migration change une colonne obligatoire, ce test casse en premier.
 */
class FactoriesSmokeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_toutes_les_factories_coeur_persistent(): void
    {
        $delegation = Delegation::factory()->create();
        $agribusiness = Agribusiness::factory()->forDelegation($delegation)->create();
        $user = User::factory()->coop($agribusiness)->create();
        $farmer = Farmer::factory()->forAgribusiness($agribusiness)->create();
        $speculation = Speculation::factory()->cacao()->create();
        $year = Year::factory()->current()->forSpeculation($speculation)->create();
        $sealed = Sealed::factory()->used()->create();

        $purchase = Purchase::factory()
            ->forYear($year)
            ->byUser($user)
            ->forFarmer($farmer)
            ->create();

        $this->assertDatabaseHas('delegations', ['id' => $delegation->id]);
        $this->assertDatabaseHas('agribusinesses', ['id' => $agribusiness->id, 'delegation_id' => $delegation->id]);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'agribusiness_id' => $agribusiness->id, 'type' => 'COOPERATIVE']);
        $this->assertDatabaseHas('farmers', ['id' => $farmer->id, 'agribusiness_id' => $agribusiness->id]);
        $this->assertDatabaseHas('years', ['id' => $year->id, 'state' => 1, 'speculation_id' => $speculation->id]);
        $this->assertDatabaseHas('sealeds', ['id' => $sealed->id, 'statut' => 'USED']);
        $this->assertDatabaseHas('purchases', [
            'id' => $purchase->id,
            'year_id' => $year->id,
            'user_id' => $user->id,
            'farmer_id' => $farmer->id,
        ]);
    }
}
