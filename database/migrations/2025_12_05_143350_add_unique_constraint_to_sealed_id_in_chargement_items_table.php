<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class AddUniqueConstraintToSealedIdInChargementItemsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * IMPORTANT: This migration assumes that duplicate sealed_id entries have already been cleaned up.
     * Before running this migration, use the Duplicate Sealed Analyzer tool to delete duplicates:
     * - URL: /developer/sealed-duplicates
     * - Action: Delete Duplicates (Keep First)
     *
     * @return void
     */
    public function up()
    {
        // Check for existing duplicates before adding the constraint
        $duplicates = DB::table('chargement_items')
            ->select('sealed_id', DB::raw('COUNT(*) as count'))
            ->whereNotNull('sealed_id')
            ->groupBy('sealed_id')
            ->havingRaw('COUNT(*) > 1')
            ->count();

        if ($duplicates > 0) {
            throw new \Exception(
                "Cannot add unique constraint: {$duplicates} sealed_id(s) still have duplicates. " .
                "Please use the Duplicate Sealed Analyzer tool at /developer/sealed-duplicates to clean up duplicates first, " .
                "then run this migration again."
            );
        }

        // Add unique index on sealed_id
        Schema::table('chargement_items', function (Blueprint $table) {
            $table->unique('sealed_id', 'chargement_items_sealed_id_unique');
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
            $table->dropUnique('chargement_items_sealed_id_unique');
        });
    }
}
