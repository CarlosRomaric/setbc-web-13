<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAgribusinessesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('agribusinesses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('reference')->unique();
            $table->string('sigle')->nullable();
            $table->string('address')->nullable();
            $table->string('email')->nullable();
            $table->string('created_year')->nullable();
            $table->integer('sms_amount')->default(0);
            $table->uuid('delegation_id')->index()->nullable();
            $table->string('departement');
            $table->string('city');
            $table->string('phone');
            $table->string('manager');
            $table->string('pos_id');
            $table->integer('status')->default(1);
            $table->timestamps();

            $table->foreign('delegation_id')
                ->references('id')
                ->on('delegations')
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
        Schema::dropIfExists('agribusinesses');
    }
}
