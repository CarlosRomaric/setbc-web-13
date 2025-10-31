<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddDepotVentePushAmountToDailyStatisticsCacheTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('daily_statistics_cache', function (Blueprint $table) {
            $table->decimal('depot_vente_push_amount', 15, 2)->default(0)->after('bank_rechargement');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('daily_statistics_cache', function (Blueprint $table) {
            $table->dropColumn('depot_vente_push_amount');
        });
    }
}
