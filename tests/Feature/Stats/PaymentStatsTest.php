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
 * Test de caractérisation des statistiques de paiement de StatsController :
 *  - calculateTotalPendingPaymentAmount()    : montant des paiements « EN ATTENTE » ;
 *  - calculateTotalUnpaidDepotVenteAmount()  : montant des dépôts-vente non réglés.
 *
 * Règles figées :
 *  - périmètre = campagne en cours (year.state = 1) de la coopérative de l'utilisateur ;
 *  - montants restitués formatés (séparateur d'espace, 0 décimale).
 */
class PaymentStatsTest extends TestCase
{
    use DatabaseTransactions;

    private Agribusiness $coop;
    private User $delegue;
    private Year $year;

    private function seedAndActAs(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $this->year = Year::factory()->current()->forSpeculation($cacao)->create();
        $this->coop = Agribusiness::factory()->create();
        $this->delegue = User::factory()->coop($this->coop)->create(['type' => 'delegue']);
        $this->actingAs($this->delegue);
    }

    public function test_pending_payment_ne_somme_que_les_en_attente(): void
    {
        $this->seedAndActAs();
        $purchase = Purchase::factory()->byUser($this->delegue)->forYear($this->year)->create();

        DB::table('purchase_sms')->insert([
            [
                'id' => (string) Str::uuid(), 'reference' => 'SMS-ATT', 'quantity' => 1,
                'purchase_id' => $purchase->id, 'user_id' => $this->delegue->id, 'year_id' => $this->year->id,
                'status' => 'EN ATTENTE', 'amount_push' => 1000, 'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'id' => (string) Str::uuid(), 'reference' => 'SMS-PAYE', 'quantity' => 1,
                'purchase_id' => $purchase->id, 'user_id' => $this->delegue->id, 'year_id' => $this->year->id,
                'status' => 'PAYE', 'amount_push' => 500, 'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        $data = (new StatsController())->calculateTotalPendingPaymentAmount()->getData(true);

        // Seul le paiement « EN ATTENTE » (1000) compte.
        $this->assertSame('1 000', $data['result']);
    }

    public function test_unpaid_depot_vente_somme_les_impayes(): void
    {
        $this->seedAndActAs();

        // Achat non réglé (status IMPAYE) avec un item de 3000, rattaché à un dépôt-vente.
        $purchase = Purchase::factory()->byUser($this->delegue)->forYear($this->year)->create(['status' => 'IMPAYE']);
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(), 'purchase_id' => $purchase->id,
            'weight' => 0, 'amount' => 3000, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('depotventes')->insert([
            'id' => (string) Str::uuid(), 'agribusiness_id' => $this->coop->id,
            'farmer_id' => $purchase->farmer_id, 'purchase_id' => $purchase->id,
            'due_date' => now()->toDateString(), 'status' => '0', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $data = (new StatsController())->calculateTotalUnpaidDepotVenteAmount()->getData(true);

        $this->assertSame('3 000', $data['result']);
    }
}
