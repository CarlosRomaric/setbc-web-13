<?php

namespace Tests\Feature\Purchase;

use App\Models\Farmer;
use App\Models\Purchase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ============================================================================
 *  FILTRE « CANAL DE PAIEMENT » : PUSH vs MOBILE MONEY
 * ============================================================================
 *
 * Le critère de recherche de l'historique s'appuie sur deux scopes du modèle :
 *   - mobileMoney() -> gateway « MOBILE MONEY » ;
 *   - push()        -> tout le reste (achats classiques, gateway NULL).
 *
 * Ces tests figent le partage : un achat tombe dans un camp et un seul.
 */
class PurchaseChannelScopeTest extends TestCase
{
    use DatabaseTransactions;

    private function purchase(?string $gateway): Purchase
    {
        $farmer = Farmer::factory()->create();

        return Purchase::create([
            'reference' => 'CHAN-' . Str::upper(Str::random(6)),
            'farmer_id' => $farmer->id,
            'type' => 'VENTE DIRECTE',
            'origin' => 'ONLINE',
            'gateway' => $gateway,
        ]);
    }

    /** mobileMoney() ne retient que les achats gateway « MOBILE MONEY ». */
    public function test_le_scope_mobile_money_ne_retient_que_le_mobile_money(): void
    {
        $mm = $this->purchase(Purchase::GATEWAY_MOBILE_MONEY);
        $classique = $this->purchase(null);

        $references = Purchase::paidByMobileMoney()->pluck('reference');

        $this->assertTrue($references->contains($mm->reference));
        $this->assertFalse($references->contains($classique->reference));
    }

    /** push() retient les achats classiques (gateway NULL) et exclut le Mobile Money. */
    public function test_le_scope_push_exclut_le_mobile_money(): void
    {
        $mm = $this->purchase(Purchase::GATEWAY_MOBILE_MONEY);
        $classique = $this->purchase(null);

        $references = Purchase::paidByPush()->pluck('reference');

        $this->assertTrue($references->contains($classique->reference));
        $this->assertFalse($references->contains($mm->reference));
    }
}
