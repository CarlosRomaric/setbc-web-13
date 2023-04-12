<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSubPrefecturesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('sub_prefectures', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->bigInteger('departement_id')->index()->unsigned();

            $table->timestamps();

            $table->foreign('departement_id')
                  ->references('id')
                  ->on('departements')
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
        Schema::dropIfExists('sous_prefectures');
    }
}
