<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateFarmersKoTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('farmers_ko', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('identifier')->nullable();
            $table->string('lastname')->nullable();
            $table->string('firstname')->nullable();
            $table->string('civility', 10)->nullable();
            $table->string('phone')->nullable();
            $table->date('birthday')->nullable();
            $table->string('other_phone')->nullable();
            $table->string('older_phone')->nullable();
            $table->string('sub_prefecture')->nullable();
            $table->string('birth_place')->nullable();
            $table->string('residence')->nullable();
            $table->string('delegation')->nullable();
            $table->string('departement')->nullable();
            $table->string('type')->nullable(); // INEXISTANT OR DOUBLON
            $table->longText('picture')->nullable();
            $table->uuid('agribusiness_id')->index()->nullable();
            $table->uuid('buyer_id')->index()->nullable();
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
        Schema::dropIfExists('farmers_ko');
    }
}
