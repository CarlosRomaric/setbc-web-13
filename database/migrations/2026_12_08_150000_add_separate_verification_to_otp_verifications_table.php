<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les deux codes se vérifient désormais par deux appels distincts : chacun a sa date
 * de vérification et ses essais. verified_at garde son sens : numéro confirmé, tous
 * les codes attendus étant bons.
 */
class AddSeparateVerificationToOtpVerificationsTable extends Migration
{
    public function up()
    {
        Schema::table('otp_verifications', function (Blueprint $table) {
            $table->dateTime('farmer_code_verified_at')->nullable();
            $table->dateTime('mobile_money_code_verified_at')->nullable();
            $table->unsignedTinyInteger('mobile_money_attempts')->default(0);
        });
    }

    public function down()
    {
        Schema::table('otp_verifications', function (Blueprint $table) {
            $table->dropColumn(['farmer_code_verified_at', 'mobile_money_code_verified_at', 'mobile_money_attempts']);
        });
    }
}
