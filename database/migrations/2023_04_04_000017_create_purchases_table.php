<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreatePurchasesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference');
            $table->uuid('farmer_id')->index();
            $table->uuid('user_id')->index();
            $table->double('amount_push');
            $table->double('latitude')->nullable();
            $table->double('longitude')->nullable();
            $table->string('origin', 100)->default('ONLINE'); // ONLINE OR OFFLINE
            $table->string('type', 50)->nullable();
            $table->uuid('year_id')->nullable();
            $table->string('reference_synchro', 40)->nullable();
            $table->string('status', 10)->nullable();
            $table->text('certifications')->nullable();
            $table->timestamps();

            $table->foreign('farmer_id')
                ->references('id')
                ->on('farmers')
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
        Schema::dropIfExists('purchases');
    }
}
