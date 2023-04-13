<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateFarmersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('farmers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('identifier')->unique();
            $table->string('lastname');
            $table->string('firstname');
            $table->string('civility', 10)->nullable();
            $table->string('phone')->unique();
            $table->date('birthday')->nullable();
            $table->string('birth_place')->nullable();
            $table->string('residence')->nullable();
            $table->string('delegation')->nullable();
            $table->longText('picture')->nullable();
            $table->uuid('agribusiness_id')->nullable();
            $table->uuid('buyer_id')->nullable();
            $table->timestamps();

            $table->foreign('agribusiness_id')
                ->references('id')
                ->on('agribusinesses')
                ->onDelete('cascade');

            $table->foreign('buyer_id')
                ->references('id')
                ->on('buyers')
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
        Schema::dropIfExists('farmers');
    }
}
