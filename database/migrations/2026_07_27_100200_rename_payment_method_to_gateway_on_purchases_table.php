<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  purchases.payment_method  ->  purchases.gateway
 * ============================================================================
 *
 * Le mobile ne nous envoie pas un « mode de paiement » à nous, il nous transmet
 * le CANAL tel qu'il le nomme, dans un champ « gateway » :
 *
 *   gateway = 'MOBILE MONEY'  -> l'argent part vers un compte Mobile Money.
 *   gateway absent / vide     -> achat direct (carte push). Le mobile ne met
 *                                RIEN quand ce n'est pas du Mobile Money.
 *
 * On aligne donc la colonne sur le vocabulaire du mobile. Deux différences avec
 * l'ancienne colonne payment_method :
 *
 *   • la valeur est la CHAÎNE BRUTE du mobile (« MOBILE MONEY », avec l'espace),
 *     pas un code interne à nous ;
 *   • il n'y a plus de valeur « PUSH » : un achat direct laisse gateway à NULL.
 *
 * Reprise des données : les achats déjà marqués 'MOBILE_MONEY' deviennent
 * 'MOBILE MONEY' ; les 'PUSH' (et les NULL d'avant) deviennent NULL, puisque le
 * direct ne porte plus de valeur.
 *
 * On ne touche PAS à purchases.mobile_money_phone : elle reste la photo de la
 * destination, figée au moment de l'achat.
 */
class RenamePaymentMethodToGatewayOnPurchasesTable extends Migration
{
    public function up()
    {
        // « MOBILE MONEY » fait 12 caractères ; 30 laisse de la marge pour d'autres
        // libellés de passerelle sans jamais tronquer.
        Schema::table('purchases', function (Blueprint $table) {
            $table->string('gateway', 30)->nullable();
        });

        DB::table('purchases')
            ->where('payment_method', 'MOBILE_MONEY')
            ->update(['gateway' => 'MOBILE MONEY']);

        Schema::table('purchases', function (Blueprint $table) {
            $table->dropColumn('payment_method');
        });
    }

    public function down()
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->string('payment_method', 20)->nullable();
        });

        DB::table('purchases')
            ->where('gateway', 'MOBILE MONEY')
            ->update(['payment_method' => 'MOBILE_MONEY']);

        Schema::table('purchases', function (Blueprint $table) {
            $table->dropColumn('gateway');
        });
    }
}
