<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAgribusinessSealedRangesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('agribusiness_sealed_ranges', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('agribusiness_delegation_mapping_id');
            $table->string('start_range', 50);
            $table->string('end_range', 50);
            $table->timestamps();

            // Foreign key constraint
            $table->foreign('agribusiness_delegation_mapping_id', 'sealed_ranges_mapping_fk')
                ->references('id')
                ->on('agribusiness_delegation_mappings')
                ->onDelete('cascade');

            // Indexes
            $table->index('agribusiness_delegation_mapping_id', 'sealed_ranges_mapping_idx');
            $table->index('start_range', 'sealed_ranges_start_idx');
            $table->index('end_range', 'sealed_ranges_end_idx');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('agribusiness_sealed_ranges');
    }
}
