<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAgribusinessDelegationMappingsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('agribusiness_delegation_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('agribusiness_reference', 50);
            $table->string('delegation_group', 50); // 'duekoue', 'agboville', 'soubre'
            $table->timestamps();

            // Indexes
            $table->index('agribusiness_reference');
            $table->index('delegation_group');
            $table->unique(['agribusiness_reference', 'delegation_group'], 'agribusiness_delegation_unique');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('agribusiness_delegation_mappings');
    }
}
