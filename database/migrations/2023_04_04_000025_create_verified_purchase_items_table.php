<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateVerifiedPurchaseItemsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('verified_purchase_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('verified_purchase_id')->index();
            $table->string('code');
            $table->string('status');
            $table->uuid('purchase_item_id')->index()->nullable();
            $table->timestamps();

            $table->foreign('verified_purchase_id')
                ->references('id')
                ->on('verified_purchases')
                ->onDelete('cascade');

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
        Schema::dropIfExists('verified_purchase_items');
    }
}

