<?php

namespace Tests\Unit\Purchase;

use App\Models\Purchase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE MONTANT TOTAL AFFICHÉ POUR UN ACHAT
 * ============================================================================
 *
 * Deux écrans montrent le total d'un achat : la colonne « Montant » de
 * l'historique et la ligne « Montant total » du détail. Les deux passent par
 * Purchase::displayTotalAmount(), pour qu'ils ne puissent pas diverger.
 *
 * La méthode a deux sources, dans cet ordre :
 *   1. total_amount_purchase — le total transmis par le mobile, qui fait foi ;
 *   2. la somme des sacs pesés — repli pour les achats antérieurs à ce champ.
 *
 * ⚠️ Sans le repli, TOUT l'historique afficherait 0 : la colonne n'existait pas
 * quand ces achats ont été enregistrés.
 */
class DisplayTotalAmountTest extends TestCase
{
    /** Fabrique un achat en mémoire, avec les sacs voulus. Aucune écriture en base. */
    private function purchaseWithItems(array $amounts): Purchase
    {
        $purchase = new Purchase();

        $purchase->setRelation('purchaseItems', new Collection(
            array_map(function ($amount) {
                return (object) ['amount' => $amount];
            }, $amounts)
        ));

        return $purchase;
    }

    /** Quand le mobile a transmis le total, c'est lui qui est affiché. */
    public function test_le_total_transmis_par_le_mobile_fait_foi(): void
    {
        $purchase = $this->purchaseWithItems([4000, 4000]);
        $purchase->total_amount_purchase = 10000;

        $this->assertSame(10000.0, $purchase->displayTotalAmount());
    }

    /** Sans total transmis, on retombe sur la somme des sacs pesés. */
    public function test_sans_total_transmis_on_somme_les_sacs(): void
    {
        $purchase = $this->purchaseWithItems([6000, 4000]);

        $this->assertSame(10000.0, $purchase->displayTotalAmount());
    }

    /** Un achat sans total ni sacs affiche 0, jamais une erreur. */
    public function test_un_achat_sans_total_ni_sacs_vaut_zero(): void
    {
        $this->assertSame(0.0, $this->purchaseWithItems([])->displayTotalAmount());
    }

    /**
     * Un total transmis à ZÉRO reste un total transmis : on ne doit pas le
     * confondre avec « absent » et repartir sur la somme des sacs.
     */
    public function test_un_total_transmis_a_zero_n_est_pas_traite_comme_absent(): void
    {
        $purchase = $this->purchaseWithItems([5000]);
        $purchase->total_amount_purchase = 0;

        $this->assertSame(0.0, $purchase->displayTotalAmount());
    }
}
