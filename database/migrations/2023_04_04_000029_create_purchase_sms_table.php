<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePurchaseSmsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('purchase_sms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference');
            $table->string('status')->nullable();
            $table->uuid('reference_panelys')->nullable();
            $table->float('amount_push')->nullable();
            $table->integer('quantity');
            $table->uuid('purchase_id')->index();
            $table->uuid('user_id')->index();
            $table->uuid('year_id')->index();
            $table->timestamps();

            $table->foreign('purchase_id')
                ->references('id')
                ->on('purchases')
                ->onDelete('cascade');

            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->onDelete('cascade');

            $table->foreign('year_id')
                ->references('id')
                ->on('years')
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
        Schema::dropIfExists('purchase_sms');
    }
}

