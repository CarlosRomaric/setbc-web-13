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
 * Test de caractérisation de StatsController::calculateWeightOfflinePurchases().
 *
 * Règle figée : somme des poids (purchase_items.weight, grammes) des achats
 * saisis HORS LIGNE (purchases.origin = 'OFFLINE') par les DÉLÉGUÉS
 * (users.type = 'delegue') de la coopérative de l'utilisateur, sur la/les
 * campagne(s) active(s) (years.state = 1 quand spéculation = 'tout'), rendu en
 * number_format(poids / 1000, 3) (chaîne).
 */
class OfflinePurchasesWeightStatsTest extends TestCase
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

    public function test_somme_les_poids_des_achats_offline_des_delegues_de_la_coop(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();
        $past = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Achats OFFLINE d'un délégué de la coop : 3000 + 2500 = 5500 g.
        $offline1 = Purchase::factory()->byUser($delegue)->forYear($current)->create(['origin' => 'OFFLINE']);
        $this->addBag($offline1->id, 3000);
        $offline2 = Purchase::factory()->byUser($delegue)->forYear($current)->create(['origin' => 'OFFLINE']);
        $this->addBag($offline2->id, 2500);

        // Bruit : achat ONLINE du même délégué => exclu.
        $online = Purchase::factory()->byUser($delegue)->forYear($current)->create(['origin' => 'ONLINE']);
        $this->addBag($online->id, 9999);

        // Bruit : achat OFFLINE d'un non-délégué de la coop => exclu.
        $nonDelegue = User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']);
        $autre = Purchase::factory()->byUser($nonDelegue)->forYear($current)->create(['origin' => 'OFFLINE']);
        $this->addBag($autre->id, 8888);

        // Bruit : achat OFFLINE du délégué mais campagne passée (state != 1) => exclu.
        $passe = Purchase::factory()->byUser($delegue)->forYear($past)->create(['origin' => 'OFFLINE']);
        $this->addBag($passe->id, 7777);

        // Utilisateur coopérative (type hors DELEGATION/CONSEIL/AUTRES) => coop = sa propre coop.
        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateWeightOfflinePurchases()->getData(true);

        // number_format(5500 / 1000, 3) = "5.500".
        $this->assertSame('5.500', $data['result']);
    }
}
