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
            $table->uuid('id', 36)->primary();
           	$table->string('pos_id', 20);
        	$table->string('sender', 15);
        	$table->string('receiver', 15);
        	$table->string('amount', 25);
        	$table->string('type', 25); // ONLINE OR OFFLINE
        	$table->string('reference', 36)->nullable();
        	$table->longText('reason')->nullable();
        	$table->uuid('user_id')->index();
            $table->string('status')->default('IMPAYE');
        	
            $table->timestamps();

            $table->foreign('user_id')
                    ->references('id')
                    ->on('users');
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
