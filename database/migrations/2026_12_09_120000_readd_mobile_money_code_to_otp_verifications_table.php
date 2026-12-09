<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remet les colonnes du second code OTP (celui envoyé au numéro Mobile Money).
 *
 * Elles avaient été retirées le 8 décembre avec les routes otp/send-mobile-money
 * et otp/verify-mobile-money, par une migration qui a pu être jouée sur certains
 * environnements. Les routes reviennent : on remet donc les colonnes là où elles
 * manquent. Là où la migration de retrait n'a jamais tourné, les colonnes sont
 * déjà présentes et rien n'est fait.
 */
class ReaddMobileMoneyCodeToOtpVerificationsTable extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('otp_verifications', 'mobile_money_code_sent_at')) {
            Schema::table('otp_verifications', function (Blueprint $table) {
                $table->string('mobile_money_code_hash', 255)->nullable();
                $table->dateTime('mobile_money_code_sent_at')->nullable();
                $table->index(['mobile_money_phone', 'mobile_money_code_sent_at'], 'otp_verifications_mm_sent_index');
            });
        }

        if (! Schema::hasColumn('otp_verifications', 'mobile_money_attempts')) {
            Schema::table('otp_verifications', function (Blueprint $table) {
                $table->dateTime('farmer_code_verified_at')->nullable();
                $table->dateTime('mobile_money_code_verified_at')->nullable();
                $table->unsignedTinyInteger('mobile_money_attempts')->default(0);
            });
        }
    }

    /**
     * Rien à défaire : ces colonnes appartiennent aux migrations qui les ont
     * créées à l'origine. Les retirer ici casserait les routes du second code.
     */
    public function down()
    {
    }
}
