<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAgribusinessSealedsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('agribusiness_sealeds', function (Blueprint $table) {
            $table->char('id', 36)->primary();
            $table->char('agribusiness_id', 36)->index();
            $table->char('sealed_id', 36)->index();
            $table->char('assigned_by', 36)->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamps();

            $table->foreign('agribusiness_id')
                ->references('id')
                ->on('agribusinesses')
                ->onDelete('restrict');

            $table->foreign('sealed_id')
                ->references('id')
                ->on('sealeds')
                ->onDelete('restrict');

            $table->foreign('assigned_by')
                ->references('id')
                ->on('users')
                ->onDelete('set null');

            $table->unique(['agribusiness_id', 'sealed_id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('agribusiness_sealeds');
    }
}