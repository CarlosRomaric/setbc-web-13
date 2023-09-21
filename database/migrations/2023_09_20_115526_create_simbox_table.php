<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSimboxTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('simbox', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number_simbox')->nullable();
            $table->uuid('delegation_id')->index();

            $table->foreign('delegation_id')
            ->references('id')
            ->on('delegations')
            ->onDelete('cascade');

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
        Schema::dropIfExists('simbox');
    }
}
