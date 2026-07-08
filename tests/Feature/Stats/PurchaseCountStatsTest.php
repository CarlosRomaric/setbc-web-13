<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Test de caractérisation de StatsController::calculateTotalPurchase().
 *
 * Règle figée : compte le NOMBRE d'achats (lignes de la table purchases) sur
 * la/les campagne(s) active(s). Périmètre :
 *  - agribusiness_id explicite (query param ou session) : achats de cette coop ;
 *  - DELEGATION : achats de sa délégation ;
 *  - admin/dev/panelys : global ;
 *  - autres (coopérative) : achats des délégués (type='delegue') de sa coop.
 * 'tout' => toutes les campagnes actives (years.state = 1).
 */
class PurchaseCountStatsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_agribusiness_explicite_compte_les_achats_actifs_de_la_coop(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();
        $past = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // 3 achats sur la campagne active.
        Purchase::factory()->count(3)->byUser($delegue)->forYear($current)->create();

        // Bruit : campagne passée (exclue) + autre coop (exclue).
        Purchase::factory()->byUser($delegue)->forYear($past)->create();
        $autreCoop = Agribusiness::factory()->create();
        $autreDelegue = User::factory()->coop($autreCoop)->create(['type' => 'delegue']);
        Purchase::factory()->byUser($autreDelegue)->forYear($current)->create();

        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'CONSEIL']));
        session(['agribusiness_id' => $coop->id, 'speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchase(request())->getData(true);

        $this->assertEquals(3, $data['result']);
    }

    public function test_user_cooperative_compte_les_achats_des_delegues_de_sa_coop(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();
        $past = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // 4 achats de délégué sur la campagne active.
        Purchase::factory()->count(4)->byUser($delegue)->forYear($current)->create();

        // Bruit : campagne passée (exclue).
        Purchase::factory()->byUser($delegue)->forYear($past)->create();
        // Bruit : achat d'un utilisateur NON délégué de la coop (exclu par le sous-select type='delegue').
        $nonDelegue = User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']);
        Purchase::factory()->byUser($nonDelegue)->forYear($current)->create();

        // Utilisateur coopérative consultant ses propres données (branche par défaut).
        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchase(request())->getData(true);

        $this->assertEquals(4, $data['result']);
    }
}
