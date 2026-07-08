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
 * Test de caractérisation de StatsController::calculateTotalPurchaseWeightAgribusiness().
 *
 * Règle figée : somme des poids (purchase_items.weight, grammes) des achats des
 * délégués (users.type = 'delegue'), restituée en tonnes formatées à 3 décimales
 * (number_format /1000 => chaîne). Un flag $without_year retire le filtre campagne
 * (toutes campagnes confondues). Périmètre : developer/panelys => global ;
 * DELEGATION => sa délégation ; autres (coopérative) => sa coopérative.
 */
class PurchaseWeightAgribusinessStatsTest extends TestCase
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

    public function test_user_cooperative_somme_les_poids_delegues_de_la_campagne_active(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();
        $past = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Campagne active : 5500 + 4200 = 9700 g.
        $achat = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achat->id, 5500);
        $this->addBag($achat->id, 4200);

        // Bruit : campagne passée (exclue quand le filtre campagne s'applique).
        $achatPasse = Purchase::factory()->byUser($delegue)->forYear($past)->create();
        $this->addBag($achatPasse->id, 1000);

        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeightAgribusiness()->getData(true);

        // number_format(9700 / 1000, 3) = "9.700".
        $this->assertSame('9.700', $data['result']);
    }

    public function test_without_year_somme_toutes_les_campagnes(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();
        $past = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // 5000 g (campagne active) + 3000 g (campagne passée) = 8000 g, toutes campagnes.
        $achatActif = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achatActif->id, 5000);
        $achatPasse = Purchase::factory()->byUser($delegue)->forYear($past)->create();
        $this->addBag($achatPasse->id, 3000);

        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']));
        session(['speculation_id' => 'tout']);

        // Flag $without_year = true : pas de filtre campagne.
        $data = (new StatsController())->calculateTotalPurchaseWeightAgribusiness(true)->getData(true);

        // number_format(8000 / 1000, 3) = "8.000".
        $this->assertSame('8.000', $data['result']);
    }
}
