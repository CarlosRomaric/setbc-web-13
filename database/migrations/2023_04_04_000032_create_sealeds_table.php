<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSealedsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('sealeds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code')->nullable();
            $table->string('statut')->nullable(); // USED, NO USED
            $table->uuid('lot_id')->index()->nullable();
            $table->uuid('purchase_id')->index()->nullable();
            $table->uuid('sealed_badge_id')->index()->nullable();
            $table->uuid('purchase_item_id')->index()->nullable();
            $table->timestamps();
          
            $table->foreign('lot_id')
                ->references('id')
                ->on('lots')
                ->onDelete('cascade');

            $table->foreign('sealed_badge_id')
                ->references('id')
                ->on('purchase_items')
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
        Schema::dropIfExists('sealeds');
    }
}

