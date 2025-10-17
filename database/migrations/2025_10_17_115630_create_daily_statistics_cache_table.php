<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDailyStatisticsCacheTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('daily_statistics_cache', function (Blueprint $table) {
            $table->id();
            $table->date('date')->index();
            $table->unsignedBigInteger('delegation_id')->nullable()->index();

            // Purchase statistics
            $table->integer('purchases_count')->default(0);

            // Payment statistics
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('push_amount', 15, 2)->default(0);
            $table->decimal('cash_amount', 15, 2)->default(0);

            // Farmer statistics
            $table->integer('unique_farmers')->default(0);

            // Rechargement statistics
            $table->decimal('total_rechargement', 15, 2)->default(0);
            $table->decimal('pos_rechargement', 15, 2)->default(0);
            $table->decimal('bank_rechargement', 15, 2)->default(0);

            $table->timestamps();

            // Unique constraint to prevent duplicates
            $table->unique(['date', 'delegation_id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('daily_statistics_cache');
    }
}
