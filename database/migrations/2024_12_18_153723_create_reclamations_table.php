<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateReclamationsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('reclamations', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->timestamp('transaction_date');
            $table->string('delegue');
            $table->string('producteur');
            $table->string('montant');
            $table->string('poids');
            $table->string('nom_prenoms')->nullable();
            $table->string('email')->nullable();
            $table->string('contact')->nullable();
            $table->string('type_reclamation');
            $table->string('piece_jointe')->nullable();
            $table->text('description')->nullable();
            $table->string('purchase_id')->nullable();
            $table->string('user_id')->nullable();
            $table->string('year_id');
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
        Schema::dropIfExists('reclamations');
    }
}
