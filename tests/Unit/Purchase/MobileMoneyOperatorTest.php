<?php

namespace Tests\Unit\Purchase;

use App\Models\Purchase;
use PHPUnit\Framework\TestCase;

/**
 * ============================================================================
 *  QUEL OPÉRATEUR MOBILE MONEY ? (d'après le préfixe du numéro)
 * ============================================================================
 *
 * Numérotation ivoirienne à 10 chiffres : 07 -> Orange, 05 -> MTN, 01 -> Moov.
 * L'opérateur sert à choisir le logo affiché dans l'historique des achats.
 */
class MobileMoneyOperatorTest extends TestCase
{
    private function mobileMoneyPurchase(?string $number): Purchase
    {
        $purchase = new Purchase();
        $purchase->gateway = Purchase::GATEWAY_MOBILE_MONEY;
        $purchase->mobile_money_phone = $number;

        return $purchase;
    }

    /** 07 -> Orange, 05 -> MTN, 01 -> Moov. */
    public function test_le_prefixe_designe_l_operateur(): void
    {
        $this->assertSame(Purchase::MM_OPERATOR_ORANGE, $this->mobileMoneyPurchase('0700000201')->mobileMoneyOperator());
        $this->assertSame(Purchase::MM_OPERATOR_MTN, $this->mobileMoneyPurchase('0500000202')->mobileMoneyOperator());
        $this->assertSame(Purchase::MM_OPERATOR_MOOV, $this->mobileMoneyPurchase('0100000203')->mobileMoneyOperator());
    }

    /** Un indicatif pays (225) devant le numéro n'empêche pas la détection. */
    public function test_l_indicatif_pays_est_ignore(): void
    {
        $this->assertSame(Purchase::MM_OPERATOR_ORANGE, $this->mobileMoneyPurchase('2250700000201')->mobileMoneyOperator());
        $this->assertSame(Purchase::MM_OPERATOR_MTN, $this->mobileMoneyPurchase('+225 05 00 00 02 02')->mobileMoneyOperator());
    }

    /** Un préfixe non reconnu ne renvoie aucun opérateur. */
    public function test_un_prefixe_inconnu_ne_renvoie_rien(): void
    {
        $this->assertNull($this->mobileMoneyPurchase('0900000000')->mobileMoneyOperator());
    }

    /** Un achat qui n'est pas Mobile Money n'a pas d'opérateur. */
    public function test_un_achat_non_mobile_money_n_a_pas_d_operateur(): void
    {
        $purchase = new Purchase();
        $purchase->gateway = null;
        $purchase->mobile_money_phone = '0700000201';

        $this->assertNull($purchase->mobileMoneyOperator());
    }
}
