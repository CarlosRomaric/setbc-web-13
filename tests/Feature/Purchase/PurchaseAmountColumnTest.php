<?php

namespace Tests\Feature\Purchase;

use App\Models\Purchase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * ============================================================================
 *  COLONNE « MONTANT RÉGLÉ : CARTE / ESPÈCE » DE L'HISTORIQUE DES ACHATS
 * ============================================================================
 *
 * La vue backend.purchase.amount montre deux montants. Selon le parcours :
 *   - Mobile Money -> montant sur le compte Mobile Money (deposit_amount) et
 *                     part en espèces (cash_amount) ;
 *   - classique    -> montant carte/push (amount_push) et part en espèces.
 *
 * La part espèces se lit dans cash_amount pour LES DEUX parcours : c'est la
 * colonne qui la porte depuis que le mobile la transmet.
 *
 * Ces tests figent ce basculement en rendant directement la vue.
 */
class PurchaseAmountColumnTest extends TestCase
{
    /** Un achat Mobile Money affiche deposit_amount et cash_amount. */
    public function test_un_achat_mobile_money_affiche_les_montants_mobile_money(): void
    {
        $purchase = new Purchase();
        $purchase->gateway = Purchase::GATEWAY_MOBILE_MONEY;
        $purchase->deposit_amount = 8000;
        $purchase->cash_amount = 2000;

        $html = view('backend.purchase.amount', ['row' => $purchase])->render();

        $this->assertStringContainsString('fa fa-mobile', $html, "L'icône Mobile Money doit apparaître.");
        $this->assertStringContainsString(format_amount(8000), $html, 'Le montant Mobile Money doit apparaître.');
        $this->assertStringContainsString(format_amount(2000), $html, 'La part espèces doit apparaître.');
        $this->assertStringNotContainsString('carte.png', $html, "Pas d'icône carte pour un achat Mobile Money.");
    }

    /** Le logo de l'opérateur remplace l'icône quand le numéro le désigne (07 -> Orange). */
    public function test_un_achat_mobile_money_affiche_le_logo_de_l_operateur(): void
    {
        $purchase = new Purchase();
        $purchase->gateway = Purchase::GATEWAY_MOBILE_MONEY;
        $purchase->mobile_money_phone = '0700000201';
        $purchase->deposit_amount = 8000;
        $purchase->cash_amount = 2000;

        $html = view('backend.purchase.amount', ['row' => $purchase])->render();

        $this->assertStringContainsString('orange.jpeg', $html, "Le logo Orange doit apparaître pour un 07.");
        $this->assertStringNotContainsString('fa fa-mobile', $html, "Pas d'icône de repli quand l'opérateur est connu.");
    }

    /** Un achat classique garde l'affichage carte (amount_push) / espèces. */
    public function test_un_achat_classique_affiche_carte_et_espece(): void
    {
        $purchase = new Purchase();
        $purchase->gateway = null;
        $purchase->amount_push = 5000;
        $purchase->cash_amount = 1000;
        // depotventes non vide -> la vue lit directement cash_amount.
        $purchase->setRelation('depotventes', new Collection([(object) ['id' => 1]]));

        $html = view('backend.purchase.amount', ['row' => $purchase])->render();

        $this->assertStringContainsString('carte.png', $html, "L'icône carte doit apparaître.");
        $this->assertStringContainsString(format_amount(5000), $html, 'Le montant carte doit apparaître.');
        $this->assertStringContainsString(format_amount(1000), $html, 'La part espèces doit apparaître.');
        $this->assertStringNotContainsString('fa fa-mobile', $html, "Pas d'icône Mobile Money pour un achat classique.");
    }
}
