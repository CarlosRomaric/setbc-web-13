<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBuyersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('buyers', function (Blueprint $table) {

            $table->uuid('id')->primary();
            $table->string('type');
            $table->string('name')->nullable();
            $table->string('commercial_register')->nullable();
            $table->string('address')->nullable();
            $table->string('email')->nullable();
            $table->string('created_year')->nullable();
            $table->string('firstname');
            $table->string('lastname');
            $table->string('phone');
            $table->string('departement');
            $table->string('delegation_id')->index()->nullable();
            $table->integer('status')->default(1)->nullable();

            $table->foreign('delegation_id')
            ->references('id')
            ->on('delegations')
            ->onDelete('cascade');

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
        Schema::dropIfExists('buyers');
    }
}
