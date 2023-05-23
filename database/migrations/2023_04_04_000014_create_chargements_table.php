<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateChargementsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('chargements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference')->unique();
            $table->uuid('user_id')->index();
            $table->uuid('speculation_id')->index();
            $table->uuid('year_id');
            $table->double('quantity');
            $table->double('load_quantity', 8, 2);
            $table->date('date');
            $table->string('status'); // En attente - Annulé - En pause - Terminé
            $table->timestamps();

            $table->foreign('user_id')
            ->references('id')
            ->on('users');

            $table->foreign('speculation_id')
            ->references('id')
            ->on('speculations');

            $table->foreign('year_id')
                ->references('id')
                ->on('years');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('chargements');
    }
}
