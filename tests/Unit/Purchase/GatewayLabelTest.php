<?php

namespace Tests\Unit\Purchase;

use App\Models\Purchase;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE LIBELLÉ DU CANAL DE PAIEMENT — CE QU'ON MONTRE DANS L'HISTORIQUE
 * ============================================================================
 *
 * Les tableaux d'achat et la fiche détail n'affichent jamais la valeur brute
 * stockée en base (« MOBILE MONEY », ou rien) : ils passent par le libellé
 * calculé ici. Ce fichier fige les cas qui comptent.
 *
 * Aucune base n'est touchée : on construit des Purchase EN MÉMOIRE et on lit
 * leurs accesseurs. On évite volontairement toArray()/toJson(), qui
 * déclencherait l'append « purchase_type » et sa requête depotventes().
 */
class GatewayLabelTest extends TestCase
{
    /** Construit un achat en mémoire, sans jamais l'enregistrer. */
    private function purchase(array $attributes = []): Purchase
    {
        return new Purchase($attributes);
    }

    // ------------------------------------------------------------------------
    // LE LIBELLÉ AFFICHÉ
    // ------------------------------------------------------------------------

    public function test_un_achat_mobile_money_s_affiche_mobile_money(): void
    {
        $purchase = $this->purchase(['gateway' => Purchase::GATEWAY_MOBILE_MONEY]);

        $this->assertSame('Mobile Money', $purchase->gateway_label);
    }

    /**
     * ⚠️ La règle qui compte : un achat direct n'envoie AUCUN gateway (le mobile ne
     * met le champ que pour le Mobile Money), et les achats antérieurs à cette
     * fonctionnalité ont gateway = NULL. Les deux doivent se lire « Direct », et
     * surtout pas un libellé vide.
     */
    public function test_un_achat_sans_gateway_s_affiche_direct(): void
    {
        $this->assertSame('Direct', $this->purchase(['gateway' => null])->gateway_label);
        $this->assertSame('Direct', $this->purchase([])->gateway_label);
    }

    // ------------------------------------------------------------------------
    // LE PRÉDICAT UTILISÉ PAR LES VUES
    // ------------------------------------------------------------------------

    public function test_is_mobile_money_ne_repond_vrai_que_pour_le_mobile_money(): void
    {
        $this->assertTrue($this->purchase(['gateway' => Purchase::GATEWAY_MOBILE_MONEY])->isMobileMoney());
        // NULL / vide n'est pas du Mobile Money : le badge doit rester « Direct ».
        $this->assertFalse($this->purchase(['gateway' => null])->isMobileMoney());
        $this->assertFalse($this->purchase(['gateway' => ''])->isMobileMoney());
    }
}
