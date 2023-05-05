<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateLotsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('lots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->integer('num')->nullable();
            $table->integer('number')->nullable();
            $table->string('state')->default('PENDING');
            $table->timestamps();
            $table->uuid('user_id')->index()->nullable();
            $table->uuid('delegation_id')->index()->nullable();
            $table->string('departement_id')->nullable();
            $table->string('type')->nullable(); // QR CODE or BARCODE


            $table->foreign('delegation_id')
                ->references('id')
                ->on('delegations')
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
        Schema::dropIfExists('lots');
    }
}

