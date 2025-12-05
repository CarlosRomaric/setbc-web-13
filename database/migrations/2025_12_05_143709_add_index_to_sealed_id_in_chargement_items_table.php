<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIndexToSealedIdInChargementItemsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * This migration adds a non-unique index on sealed_id to improve query performance.
     * Unlike the unique constraint migration, this can be run even with duplicate sealed_id entries.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('chargement_items', function (Blueprint $table) {
            $table->index('sealed_id', 'chargement_items_sealed_id_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('chargement_items', function (Blueprint $table) {
            $table->dropIndex('chargement_items_sealed_id_index');
        });
    }
}
