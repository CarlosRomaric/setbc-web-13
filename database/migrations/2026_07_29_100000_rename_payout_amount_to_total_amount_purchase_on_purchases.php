<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  payout_amount DEVIENT total_amount_purchase
 * ============================================================================
 *
 * Le nom « payout_amount » était trompeur. Il datait d'un moment où l'on pensait
 * la colonne comme « ce qui est reversé au producteur en espèces ». Dans le
 * modèle retenu, ce n'est pas ça : cette colonne porte le MONTANT TOTAL DE
 * L'ACHAT, quel que soit le parcours de paiement.
 *
 * Les quatre montants d'un achat se lisent désormais ainsi :
 *
 *   total_amount_purchase -> le montant TOTAL de l'achat (toute la pesée).
 *   cash_amount           -> la part réglée en ESPÈCES, parcours Mobile Money
 *                            comme parcours PUSH.
 *   amount_push           -> la part créditée sur la CARTE PUSH (parcours PUSH).
 *   deposit_amount        -> la part versée en MOBILE MONEY (parcours MM).
 *
 * Autrement dit : total_amount_purchase = cash_amount + amount_push + deposit_amount.
 *
 * ⚠️ Seule la table `purchases` est concernée. La table `farmer_payouts` garde SA
 * colonne payout_amount : là-bas, le nom est exact — c'est le montant du transfert
 * Mobile Money envoyé au prestataire.
 *
 * Le renommage préserve les données existantes : aucune valeur n'est perdue, la
 * colonne change seulement de nom.
 */
class RenamePayoutAmountToTotalAmountPurchaseOnPurchases extends Migration
{
    /** Le moteur RÉEL : « dblib » comme « sqlsrv » désignent SQL Server (FreeTDS). */
    private function isSqlServer(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['sqlsrv', 'dblib'], true);
    }

    public function up()
    {
        // Migration déjà passée (ou base repartie de zéro) : on ne fait rien.
        if (! Schema::hasColumn('purchases', 'payout_amount')) {
            return;
        }

        if ($this->isSqlServer()) {
            // sp_rename est la voie native SQL Server. On passe par elle plutôt que
            // par renameColumn() de Laravel, qui délègue à Doctrine DBAL et bute
            // régulièrement sur les types SQL Server.
            DB::statement("EXEC sp_rename 'purchases.payout_amount', 'total_amount_purchase', 'COLUMN'");

            return;
        }

        Schema::table('purchases', function ($table) {
            $table->renameColumn('payout_amount', 'total_amount_purchase');
        });
    }

    public function down()
    {
        if (! Schema::hasColumn('purchases', 'total_amount_purchase')) {
            return;
        }

        if ($this->isSqlServer()) {
            DB::statement("EXEC sp_rename 'purchases.total_amount_purchase', 'payout_amount', 'COLUMN'");

            return;
        }

        Schema::table('purchases', function ($table) {
            $table->renameColumn('total_amount_purchase', 'payout_amount');
        });
    }
}
