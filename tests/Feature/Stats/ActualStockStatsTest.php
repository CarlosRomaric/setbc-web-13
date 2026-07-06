<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Agribusiness;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Test de caractérisation de StatsController::total_stock_loading() et
 * calculateActualStock().
 *
 * Règles figées :
 *  - total_stock_loading : somme des poids chargés (grammes) de la coopérative,
 *    sans filtre d'année ni de statut ;
 *  - calculateActualStock : (poids acheté − poids chargé) / 1000, borné à 0,
 *    poids acheté = somme des purchase_items des achats des délégués (type 'delegue')
 *    de la coopérative ; restitué formaté à 3 décimales.
 */
class ActualStockStatsTest extends TestCase
{
    use DatabaseTransactions;

    private User $delegue;

    /** Coopérative + délégué + 8000 g chargés + 20000 g achetés. */
    private function seedAndActAs(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $year = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $this->delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Chargements (pas de filtre statut/année ici) : 5000 + 3000 = 8000 g.
        foreach ([5000, 3000] as $i => $weight) {
            $chargement = Chargement::create([
                'user_id' => $this->delegue->id,
                'year_id' => $year->id,
                'speculation_id' => $cacao->id,
                'status' => $i === 0 ? 'Terminé' : 'En attente',
            ]);
            ChargementItem::create(['chargement_id' => $chargement->id, 'weight' => $weight]);
        }

        // Achat par le délégué : purchase_item de 20000 g.
        // Insertion directe (DB::table) plutôt que PurchaseItem::create : l'observer
        // PurchaseItemObserver diffère une mise à jour via register_shutdown_function,
        // incompatible avec le cycle de vie des tests (le callback s'exécuterait après
        // le rollback de la transaction). Les requêtes de stats lisent purchase_items
        // directement : l'état pertinent est identique.
        $purchase = Purchase::factory()->byUser($this->delegue)->forYear($year)->create();
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $purchase->id,
            'weight' => 20000,
            'amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->delegue);
    }

    public function test_total_stock_loading_somme_les_poids_charges_en_grammes(): void
    {
        $this->seedAndActAs();

        $total = (new StatsController())->total_stock_loading();

        $this->assertEquals(8000, $total);
    }

    public function test_actual_stock_est_achats_moins_chargements_en_tonnes(): void
    {
        $this->seedAndActAs();

        $data = (new StatsController())->calculateActualStock()->getData(true);

        // (20000 - 8000) / 1000 = 12.000 tonnes.
        $this->assertSame('12.000', $data['result']);
    }
}
