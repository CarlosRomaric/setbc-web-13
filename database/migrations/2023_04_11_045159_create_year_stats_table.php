<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateYearStatsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('year_stats', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('year_id')->index();
            $table->float('total_weight_purchase');
            $table->integer('total_purchase');
            $table->float('percent');
            $table->timestamps();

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
        Schema::dropIfExists('year_stats');
    }
}
