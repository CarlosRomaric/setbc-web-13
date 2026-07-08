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
 * Test de caractérisation de StatsController::calculateTotalPurchaseWeight().
 *
 * Règle figée : somme des poids (purchase_items.weight, en grammes) des achats
 * réalisés par les délégués (users.type = 'delegue') sur la/les campagne(s)
 * active(s), restituée en tonnes arrondies à 3 décimales (/1000).
 * Périmètre : session agribusiness_id prioritaire ; sinon DELEGATION => sa
 * délégation ; admin/dev/panelys => global ; autres (coopérative) => sa coop.
 * Filtre spéculation : session('speculation_id'), 'tout' = toutes les campagnes actives.
 */
class PurchaseWeightStatsTest extends TestCase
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

    public function test_user_cooperative_somme_les_poids_delegues_de_sa_coop_en_tonnes(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();
        $past = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // 5500 + 4200 = 9700 g sur la campagne active => 9.700 t.
        $achat = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achat->id, 5500);
        $this->addBag($achat->id, 4200);

        // Bruit : campagne passée (exclue).
        $achatPasse = Purchase::factory()->byUser($delegue)->forYear($past)->create();
        $this->addBag($achatPasse->id, 1000);

        // Bruit : autre coopérative (exclue).
        $autreCoop = Agribusiness::factory()->create();
        $autreDelegue = User::factory()->coop($autreCoop)->create(['type' => 'delegue']);
        $achatAutre = Purchase::factory()->byUser($autreDelegue)->forYear($current)->create();
        $this->addBag($achatAutre->id, 2000);

        // Utilisateur coopérative (branche par défaut : sa propre coop).
        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeight()->getData(true);

        $this->assertEquals(9.7, $data['result']);
    }

    public function test_consultation_coop_precise_somme_les_poids_de_cette_coop(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // 6000 + 1000 = 7000 g => 7.000 t.
        $achat = Purchase::factory()->byUser($delegue)->forYear($current)->create();
        $this->addBag($achat->id, 6000);
        $this->addBag($achat->id, 1000);

        // Bruit : autre coop (exclue par le filtre agribusiness_id de la session).
        $autreCoop = Agribusiness::factory()->create();
        $autreDelegue = User::factory()->coop($autreCoop)->create(['type' => 'delegue']);
        $achatAutre = Purchase::factory()->byUser($autreDelegue)->forYear($current)->create();
        $this->addBag($achatAutre->id, 3000);

        // Profil consultant une coopérative précise (session).
        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'CONSEIL']));
        session(['agribusiness_id' => $coop->id, 'speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPurchaseWeight()->getData(true);

        $this->assertEquals(7.0, $data['result']);
    }
}
