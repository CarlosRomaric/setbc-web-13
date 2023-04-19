<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDelegationsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('delegations', function (Blueprint $table) {
            
            $table->uuid('id')->primary();
            $table->string('identifier');
            $table->string('delegation_name');
            $table->string('manager_firstname');
            $table->string('manager_lastname');
            $table->string('manager_phone_2');
            $table->string('manager_email');
            $table->string('manager_name')->nullable();
            $table->string('matricule')->unique();
            $table->string('city');
            $table->string('manager_phone');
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
        Schema::table('delegations', function (Blueprint $table) {
            //
        });
    }
}
