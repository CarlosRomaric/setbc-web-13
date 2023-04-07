<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPurchaseItemIdToSealedsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('sealeds', function (Blueprint $table) {
            
            $table->uuid('purchase_item_id')->nullable();
            $table->foreign('purchase_item_id')
                ->references('id')
                ->on('purchase_items')
                ->onDelete('cascade');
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
