<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le SECOND code de la confirmation Mobile Money, envoyé au numéro Mobile Money.
 *
 * Il vit sur la même ligne que le code du producteur : c'est une seule demande,
 * avec une seule expiration et un seul compteur d'essais. Colonnes nullables : les
 * confirmations passées n'ont eu qu'un code, et restent valables.
 */
class AddMobileMoneyCodeToOtpVerificationsTable extends Migration
{
    public function up()
    {
        Schema::table('otp_verifications', function (Blueprint $table) {
            $table->string('mobile_money_code_hash', 255)->nullable();
            $table->dateTime('mobile_money_code_sent_at')->nullable();

            /** « Quand a-t-on écrit à ce numéro pour la dernière fois ? » (anti-rafale) */
            $table->index(['mobile_money_phone', 'mobile_money_code_sent_at'], 'otp_verifications_mm_sent_index');
        });
    }

    public function down()
    {
        // L'index d'abord : SQL Server refuse de supprimer une colonne indexée.
        Schema::table('otp_verifications', function (Blueprint $table) {
            $table->dropIndex('otp_verifications_mm_sent_index');
        });

        Schema::table('otp_verifications', function (Blueprint $table) {
            $table->dropColumn(['mobile_money_code_hash', 'mobile_money_code_sent_at']);
        });
    }
}
