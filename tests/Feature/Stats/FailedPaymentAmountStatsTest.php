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
 * Test de caractérisation de StatsController::paiementFailedTotalAmount().
 *
 * Règles figées :
 *  - somme des `amount` des paiements échoués au statut IMPAYE ;
 *  - lien paiement_failed → purchase via la colonne `reference` ;
 *  - non-admin : restreint à sa coopérative (via purchase.user.agribusiness_id) ;
 *  - filtre spéculation via purchase.year.speculation_id (session, 'tout' = pas de filtre).
 */
class FailedPaymentAmountStatsTest extends TestCase
{
    use DatabaseTransactions;

    private function failedPayment(string $reference, User $user, int $amount, string $status): void
    {
        DB::table('paiement_failed')->insert([
            'id' => (string) Str::uuid(),
            'pos_id' => 'POS', 'sender' => 'S', 'receiver' => 'R',
            'amount' => $amount, 'type' => 'PUSH', 'reference' => $reference,
            'user_id' => $user->id, 'status' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_somme_les_impayes_de_sa_cooperative_pour_la_speculation(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $year = Year::factory()->current()->forSpeculation($cacao)->create();

        // Coopérative de l'utilisateur : un IMPAYE (5000) + un PAYE (999, exclu).
        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);
        $purchase = Purchase::factory()->byUser($delegue)->forYear($year)->create(['reference' => 'PUR-A']);
        $this->failedPayment('PUR-A', $delegue, 5000, 'IMPAYE');
        $this->failedPayment('PUR-A', $delegue, 999, 'PAYE');

        // Autre coopérative : un IMPAYE (7777) qui ne doit PAS compter.
        $coopB = Agribusiness::factory()->create();
        $delegueB = User::factory()->coop($coopB)->create(['type' => 'delegue']);
        Purchase::factory()->byUser($delegueB)->forYear($year)->create(['reference' => 'PUR-B']);
        $this->failedPayment('PUR-B', $delegueB, 7777, 'IMPAYE');

        $this->actingAs($delegue);
        session(['speculation_id' => $cacao->id]);

        $data = (new StatsController())->paiementFailedTotalAmount()->getData(true);

        // Seul l'IMPAYE de sa coopérative sur la spéculation courante compte.
        $this->assertSame('5 000', $data['result']);
    }
}
