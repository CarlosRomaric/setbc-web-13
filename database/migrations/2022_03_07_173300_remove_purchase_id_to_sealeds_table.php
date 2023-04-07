<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class RemovePurchaseIdToSealedsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('sealeds', function (Blueprint $table) {
            
            Schema::table('sealeds', function (Blueprint $table) {
                $table->dropForeign('sealeds_purchase_id_foreign');
                $table->dropColumn('purchase_id');
            });
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('sealeds', function (Blueprint $table) {
            //
        });
    }
}
