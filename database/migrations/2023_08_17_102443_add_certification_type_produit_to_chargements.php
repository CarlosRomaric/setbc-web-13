<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddCertificationTypeProduitToChargements extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('chargements', function (Blueprint $table) {
            // Add 'type_produit' column if it doesn't exist
            if (!Schema::hasColumn('chargements', 'type_produit')) {
                $table->string('type_produit')->nullable();
            }
            
            // Add 'certification_id' column if it doesn't exist
            if (!Schema::hasColumn('chargements', 'certification_id')) {
                $table->uuid('certification_id')->index();
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('chargements', function (Blueprint $table) {
            $table->dropColumn('type_produit');
            $table->dropColumn('certification_id');
        });
    }
}
