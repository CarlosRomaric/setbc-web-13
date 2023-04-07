<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreatePaiementFailedTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('paiement_failed', function (Blueprint $table) {
            $table->uuid('id')->primary();
           	$table->string('pos_id');
        	$table->string('sender');
        	$table->string('receiver');
        	$table->string('amount');
        	$table->string('type'); // ONLINE OR OFFLINE
        	$table->string('reference');
        	$table->longText('reason')->nullable();
        	$table->uuid('user_id');
        	$table->foreign('user_id')->references('id')->on('users');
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
        Schema::dropIfExists('paiement_failed');
    }
}
