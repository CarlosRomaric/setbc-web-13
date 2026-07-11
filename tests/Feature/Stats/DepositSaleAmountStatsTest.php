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
 * Test de caractérisation de StatsController::calculateTotalDepositSaleAmount().
 *
 * Règles figées :
 *  - somme des purchase_items.amount des achats rattachés à un dépôt-vente
 *    au statut 0 (non soldé) de la coopérative vue ;
 *  - filtre spéculation via years.speculation_id (session, 'tout' = pas de filtre) ;
 *  - montant restitué formaté (format_amount).
 */
class DepositSaleAmountStatsTest extends TestCase
{
    use DatabaseTransactions;

    /** Achat + item + dépôt-vente pour une coopérative, avec un statut de dépôt-vente donné. */
    private function depotVente(Agribusiness $coop, User $delegue, Year $year, int $amount, string $status): void
    {
        $purchase = Purchase::factory()->byUser($delegue)->forYear($year)->create();
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(), 'purchase_id' => $purchase->id,
            'weight' => 0, 'amount' => $amount, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('depotventes')->insert([
            'id' => (string) Str::uuid(), 'agribusiness_id' => $coop->id,
            'farmer_id' => $purchase->farmer_id, 'purchase_id' => $purchase->id,
            'due_date' => now()->toDateString(), 'status' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_somme_les_depots_vente_non_soldes_de_la_cooperative(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $year = Year::factory()->current()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Dépôt-vente non soldé (status 0) de 4000 => compté.
        $this->depotVente($coop, $delegue, $year, 4000, '0');
        // Dépôt-vente soldé (status 1) de 999 => exclu.
        $this->depotVente($coop, $delegue, $year, 999, '1');

        // Autre coopérative, non soldé 7777 => exclu (hors périmètre).
        $coopB = Agribusiness::factory()->create();
        $delegueB = User::factory()->coop($coopB)->create(['type' => 'delegue']);
        $this->depotVente($coopB, $delegueB, $year, 7777, '0');

        $this->actingAs($delegue);
        session(['speculation_id' => $cacao->id]);

        $data = (new StatsController())->calculateTotalDepositSaleAmount()->getData(true);

        $this->assertSame('4 000', $data['result']);
    }
}
