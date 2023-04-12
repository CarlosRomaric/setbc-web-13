<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateChargementItemsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('chargement_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('chargement_id');
            $table->string('storage_id');
            $table->uuid('user_id');
            $table->double('weight', 8, 2);
            $table->timestamps();


            $table->foreign('chargement_id')
            ->references('id')
            ->on('chargements')
            ->onDelete('cascade');

            $table->foreign('storage_id')
            ->references('id')
            ->on('storages')
            ->onDelete('cascade');

            $table->foreign('user_id')
            ->references('id')
            ->on('users')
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
        Schema::dropIfExists('chargement_items');
    }
}
