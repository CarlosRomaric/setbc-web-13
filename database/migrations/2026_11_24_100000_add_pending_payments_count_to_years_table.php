<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nombre de paiements en attente, saisi par campagne.
 *
 * C'est une valeur STOCKÉE, pas calculée : l'API GET /api/v1/pending-payments
 * la renvoie telle quelle. Default 0 pour que les campagnes existantes aient
 * une valeur sans reprise de données.
 */
class AddPendingPaymentsCountToYearsTable extends Migration
{
    public function up()
    {
        Schema::table('years', function (Blueprint $table) {
            $table->unsignedInteger('pending_payments_count')->default(0);
        });
    }

    public function down()
    {
        Schema::table('years', function (Blueprint $table) {
            $table->dropColumn('pending_payments_count');
        });
    }
}
