<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateDepartementsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('departements', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('delegation_id')->index();
            $table->string('code_ccc')->nullable();
            $table->bigInteger('region_id')->index()->nullable()->unsigned();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('delegation_id')
            ->references('id')
            ->on('delegations')
            ->onDelete('cascade');

            $table->foreign('region_id')
            ->references('id')
            ->on('regions')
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
        Schema::dropIfExists('departements');
    }
}
