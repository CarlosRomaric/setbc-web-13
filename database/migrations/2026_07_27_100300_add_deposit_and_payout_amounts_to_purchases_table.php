<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LES MONTANTS D'UN RÈGLEMENT MOBILE MONEY
 * ============================================================================
 *
 * Quand le producteur choisit d'être réglé par Mobile Money, l'argent ne passe
 * plus par son compte push : il part directement sur son compte Mobile Money.
 * Le mobile nous transmet alors deux montants, qu'on enregistre ici :
 *
 *   deposit_amount -> le montant versé sur le compte MOBILE MONEY du producteur.
 *   payout_amount  -> le montant réglé en ESPÈCES.
 *
 * ⚠️ POUR L'INSTANT, ON NE FAIT QUE LES ENREGISTRER. L'API de versement Mobile
 * Money n'existe pas encore : ces colonnes conservent l'intention (« voilà ce qui
 * devra partir en Mobile Money, voilà ce qui a été payé en espèces »). Le jour où
 * l'API Panelys de cash-out sera disponible, c'est de ces deux colonnes qu'on
 * partira.
 *
 * Les deux restent NULL pour un achat direct (gateway ≠ « MOBILE MONEY ») : elles
 * n'ont de sens que pour un règlement Mobile Money.
 *
 * Type « double » comme amount_push et cash_amount, pour rester homogène avec les
 * autres montants de la table.
 */
class AddDepositAndPayoutAmountsToPurchasesTable extends Migration
{
    public function up()
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->double('deposit_amount')->nullable();
            $table->double('payout_amount')->nullable();
        });
    }

    public function down()
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropColumn(['deposit_amount', 'payout_amount']);
        });
    }
}
