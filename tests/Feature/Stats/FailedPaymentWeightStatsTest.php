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
 * Test de caractérisation de StatsController::calculateTotalPaiementFailedWeight().
 *
 * Règle figée : somme des poids (purchase_items.weight, grammes) des achats dont
 * la `reference` figure dans `paiement_failed` (paiements échoués des DÉLÉGUÉS,
 * users.type = 'delegue', SANS filtre de statut), sur la/les campagne(s)
 * active(s), rendu en number_format(poids / 1000, 3) (chaîne, kg). Périmètre :
 *  - profil rattaché à une coop : délégués de SA coop (403 si aucune coop) ;
 *  - profil CONSEIL/DELEGATION/AUTRES en 'tout' : TOUS les délégués (agrégat).
 */
class FailedPaymentWeightStatsTest extends TestCase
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

    private function failedPayment(string $reference, User $user): void
    {
        DB::table('paiement_failed')->insert([
            'id' => (string) Str::uuid(),
            'pos_id' => 'POS', 'sender' => 'S', 'receiver' => 'R',
            'amount' => 1000, 'type' => 'PUSH', 'reference' => $reference,
            'user_id' => $user->id, 'status' => 'IMPAYE',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_profil_coop_somme_les_poids_des_paiements_echoues_de_ses_delegues(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();
        $past = Year::factory()->past()->forSpeculation($cacao)->create();

        $coop = Agribusiness::factory()->create();
        $delegue = User::factory()->coop($coop)->create(['type' => 'delegue']);

        // Deux achats en paiement échoué : 3000 + 2000 = 5000 g.
        $a = Purchase::factory()->byUser($delegue)->forYear($current)->create(['reference' => 'PUR-A']);
        $this->addBag($a->id, 3000);
        $this->failedPayment('PUR-A', $delegue);
        $b = Purchase::factory()->byUser($delegue)->forYear($current)->create(['reference' => 'PUR-B']);
        $this->addBag($b->id, 2000);
        $this->failedPayment('PUR-B', $delegue);

        // Bruit : achat SANS paiement échoué => exclu.
        $c = Purchase::factory()->byUser($delegue)->forYear($current)->create(['reference' => 'PUR-C']);
        $this->addBag($c->id, 9999);

        // Bruit : paiement échoué d'un délégué d'une AUTRE coop => exclu.
        $coopB = Agribusiness::factory()->create();
        $delegueB = User::factory()->coop($coopB)->create(['type' => 'delegue']);
        $d = Purchase::factory()->byUser($delegueB)->forYear($current)->create(['reference' => 'PUR-D']);
        $this->addBag($d->id, 8888);
        $this->failedPayment('PUR-D', $delegueB);

        // Bruit : paiement échoué sur une campagne passée (state != 1) => exclu.
        $e = Purchase::factory()->byUser($delegue)->forYear($past)->create(['reference' => 'PUR-E']);
        $this->addBag($e->id, 7777);
        $this->failedPayment('PUR-E', $delegue);

        // Profil rattaché à une coop (type COOPERATIVE, hors CONSEIL/DELEGATION/AUTRES).
        $this->actingAs(User::factory()->coop($coop)->create(['type' => 'COOPERATIVE']));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPaiementFailedWeight()->getData(true);

        // number_format(5000 / 1000, 3) = "5.000".
        $this->assertSame('5.000', $data['result']);
    }

    public function test_profil_global_agrege_les_paiements_echoues_de_tous_les_delegues(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $current = Year::factory()->current()->forSpeculation($cacao)->create();
        $past = Year::factory()->past()->forSpeculation($cacao)->create();

        // Deux coops distinctes, un délégué chacune, paiements échoués : 4000 + 1000 = 5000 g.
        $coopA = Agribusiness::factory()->create();
        $delegueA = User::factory()->coop($coopA)->create(['type' => 'delegue']);
        $a = Purchase::factory()->byUser($delegueA)->forYear($current)->create(['reference' => 'GLB-A']);
        $this->addBag($a->id, 4000);
        $this->failedPayment('GLB-A', $delegueA);

        $coopB = Agribusiness::factory()->create();
        $delegueB = User::factory()->coop($coopB)->create(['type' => 'delegue']);
        $b = Purchase::factory()->byUser($delegueB)->forYear($current)->create(['reference' => 'GLB-B']);
        $this->addBag($b->id, 1000);
        $this->failedPayment('GLB-B', $delegueB);

        // Bruit : paiement échoué d'un NON-délégué (type COOPERATIVE) => exclu.
        $nonDelegue = User::factory()->coop($coopA)->create(['type' => 'COOPERATIVE']);
        $c = Purchase::factory()->byUser($nonDelegue)->forYear($current)->create(['reference' => 'GLB-C']);
        $this->addBag($c->id, 8888);
        $this->failedPayment('GLB-C', $nonDelegue);

        // Bruit : campagne passée (state != 1) => exclu.
        $d = Purchase::factory()->byUser($delegueA)->forYear($past)->create(['reference' => 'GLB-D']);
        $this->addBag($d->id, 7777);
        $this->failedPayment('GLB-D', $delegueA);

        // Profil AUTRES en 'tout' => agrégat global de tous les délégués.
        $this->actingAs(User::factory()->create(['type' => 'AUTRES']));
        session(['speculation_id' => 'tout']);

        $data = (new StatsController())->calculateTotalPaiementFailedWeight()->getData(true);

        // number_format(5000 / 1000, 3) = "5.000".
        $this->assertSame('5.000', $data['result']);
    }

    public function test_profil_coop_sans_cooperative_renvoie_403(): void
    {
        Speculation::factory()->cacao()->create();
        // Campagne active requise par le constructeur de StatsController.
        $cacao = Speculation::first();
        Year::factory()->current()->forSpeculation($cacao)->create();

        // Profil « coop » (type COOPERATIVE) mais sans coopérative rattachée.
        $this->actingAs(User::factory()->create(['type' => 'COOPERATIVE', 'agribusiness_id' => null]));
        session(['speculation_id' => 'tout']);

        $response = (new StatsController())->calculateTotalPaiementFailedWeight();

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('Utilisateur non associé à une coopérative.', $response->getData(true)['error']);
    }
}
