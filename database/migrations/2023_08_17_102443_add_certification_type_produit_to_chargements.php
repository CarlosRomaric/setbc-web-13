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
            $table->string('type_produit')->nullable();
            $table->uuid('certification_id')->index();

            $table->foreign('certification_id')
            ->references('id')
            ->on('certifications')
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
        Schema::table('chargements', function (Blueprint $table) {
            $table->dropColumn('type_produit');
            $table->dropColumn('certification_id');
        });
    }
}
