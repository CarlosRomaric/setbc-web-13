<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Test de caractérisation de StatsController::calculateTotalPurchaseWeightSaleDeposit().
 *
 * Règle figée : somme des poids (purchase_items.weight, grammes) des achats en
 * DÉPÔT-VENTE NON SOLDÉS (depotventes.status = 0) sur la/les campagne(s) active(s),
 * en tonnes arrondies à 3 décimales (/1000). Périmètre : coopérative de l'utilisateur
 * si présente ; sinon coop consultée (session) ; DELEGATION ; CONSEIL ; sinon global.
 */
class DepotVenteWeightStatsTest extends TestCase
{
    use DatabaseTransactions;

    private function addBag(string $purchaseId, float $weight): void
    {
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $purchaseId,
            'code' => (string) Str::uuid(),
            'weight' => $weight,
            'amount' => 1000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function addDepotVente(Purchase $purchase, string $agribusinessId, string $status = '0'): void
    {
        DB::table('depotventes')->insert([
            'id' => (string) Str::uuid(),
            'agribusiness_id' => $agribusinessId,
            'farmer_id' => $purchase->farmer_id,
            'purchase_id' => $purchase->id,
            'due_date' => now()->addMonth()->toDateString(),
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_user_cooperative_somme_les_depots_ventes_non_soldes_de_sa_coop(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Dépôt-vente NON soldé (status 0) : 5500 + 4200 = 9700 g.
        $achat = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achat->id, 5500);
        $this->addBag($achat->id, 4200);
        $this->addDepotVente($achat, $coop->id, '0');

        // Bruit : dépôt-vente SOLDÉ (status 1) => exclu.
        $achatSolde = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achatSolde->id, 3000);
        $this->addDepotVente($achatSolde, $coop->id, '1');

        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeightSaleDeposit()->getData(true);

        // round(9700 / 1000, 3) = 9.7.
        $this->assertEquals(9.7, $data['result']);
    }

    public function test_profil_global_somme_tous_les_depots_ventes_non_soldes_actifs(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();
        $past = Year::factory()->past()->forSpeculation($cacao)->create();

        $coopA = Agribusiness::factory()->create();
        $delegueA = User::factory()->coop($coopA)->create(['type' => 'delegue']);
        $coopB = Agribusiness::factory()->create();
        $delegueB = User::factory()->coop($coopB)->create(['type' => 'delegue']);

        // Deux coops, campagne active, non soldés : 6000 + 1000 = 7000 g.
        $achatA = Purchase::factory()->byUser($delegueA)->forYear($current)->create();
        $this->addBag($achatA->id, 6000);
        $this->addDepotVente($achatA, $coopA->id, '0');

        $achatB = Purchase::factory()->byUser($delegueB)->forYear($current)->create();
        $this->addBag($achatB->id, 1000);
        $this->addDepotVente($achatB, $coopB->id, '0');

        // Bruit : campagne passée (exclue car years.state != 1).
        $achatPasse = Purchase::factory()->byUser($delegueA)->forYear($past)->create();
        $this->addBag($achatPasse->id, 9999);
        $this->addDepotVente($achatPasse, $coopA->id, '0');

        // Profil sans coopérative, non CONSEIL/DELEGATION => branche globale.
        $this->actingAs(User::factory()->create(['type' => 'AUTRES']));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeightSaleDeposit()->getData(true);

        // round(7000 / 1000, 3) = 7.0 (les campagnes actives seulement).
        $this->assertEquals(7.0, $data['result']);
    }
}
