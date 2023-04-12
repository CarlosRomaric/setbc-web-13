<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateYearsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('years', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->string('name');
            $table->double('price', 8,2);
            $table->integer('tare');
        	$table->integer('push_percent')->nullable();
            $table->string('year');
            $table->string('month_start_at');
            $table->string('year_start_at');
            $table->string('month_end_at');
            $table->string('year_end_at');
            $table->double('yield', 8,2);
            $table->double('min_weight', 8,2);
            $table->double('max_weight', 8,2);
            $table->integer('state');
            $table->string('speculation_id')->index();
            $table->string('code_ccc');
            $table->timestamps();

            $table->foreign('speculation_id')
            ->references('id')
            ->on('speculations')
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
        Schema::dropIfExists('years');
    }
}
