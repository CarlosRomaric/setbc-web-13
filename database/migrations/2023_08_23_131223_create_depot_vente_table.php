<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDepotVenteTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('depotventes', function (Blueprint $table) {

            $table->uuid('id')->primary();

            $table->uuid('agribusiness_id');

            // Foreign key to farmers table
            $table->uuid('farmer_id');

            // Foreign key to purchases table
            $table->uuid('purchase_id');

            // Due date field
            $table->date('due_date');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('depot_ventes');
    }
}
