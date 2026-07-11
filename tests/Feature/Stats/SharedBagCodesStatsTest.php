<?php

namespace Tests\Feature\Stats;

use App\Http\Controllers\Admin\StatsController;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Test de caractérisation de StatsController::sharedBagCodes() (vue diagnostic).
 *
 * Règle figée : un code de sac (purchase_items.code) est « partagé » s'il
 * apparaît dans AU MOINS deux spéculations distinctes parmi les campagnes
 * ACTIVES (years.state = 1). La vue reçoit `total` (nb de codes partagés) et
 * `details` (Collection groupée par code).
 */
class SharedBagCodesStatsTest extends TestCase
{
    use DatabaseTransactions;

    private function addBag(string $purchaseId, string $code): void
    {
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $purchaseId,
            'code' => $code,
            'weight' => 60,
            'amount' => 1000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_detecte_les_codes_partages_entre_plusieurs_speculations(): void
    {
        $cacao = Speculation::factory()->cacao()->create();
        $cafe = Speculation::factory()->cafe()->create();
        $yCacao = Year::factory()->current()->forSpeculation($cacao)->create();
        $yCafe = Year::factory()->current()->forSpeculation($cafe)->create();

        // Code présent dans Cacao ET Café (campagnes actives) => partagé.
        $pCacao = Purchase::factory()->forYear($yCacao)->create();
        $this->addBag($pCacao->id, 'SHARED');
        $pCafe = Purchase::factory()->forYear($yCafe)->create();
        $this->addBag($pCafe->id, 'SHARED');

        // Bruit : code présent dans une seule spéculation => exclu.
        $this->addBag($pCacao->id, 'SOLO');

        // Bruit : code présent dans 2 spéculations mais l'une est INACTIVE
        // (campagne passée) => côté actif il n'apparaît que dans Cacao => exclu.
        $cafePast = Year::factory()->past()->forSpeculation($cafe)->create();
        $pPast = Purchase::factory()->forYear($cafePast)->create();
        $this->addBag($pPast->id, 'INACTIF');
        $pCacao2 = Purchase::factory()->forYear($yCacao)->create();
        $this->addBag($pCacao2->id, 'INACTIF');

        $this->actingAs(User::factory()->create());

        $response = (new StatsController())->sharedBagCodes();
        $data = $response->getData();

        $this->assertSame('backend.diagnostic.shared-bag-codes', $response->getName());
        $this->assertEquals(1, $data['total']);
        $this->assertTrue($data['details']->has('SHARED'));
        $this->assertFalse($data['details']->has('SOLO'));
        $this->assertFalse($data['details']->has('INACTIF'));
    }
}
