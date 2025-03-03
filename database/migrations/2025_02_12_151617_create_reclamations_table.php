<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateReclamationsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('reclamations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference')->nullbale()->unique();
            $table->string('initiator')->nullbale();
            $table->string('email')->index()->nullable();
            $table->string('phone')->index()->nullable();
            $table->string('reclamation_type')->nullable();
            $table->mediumText('description')->nullable();
            $table->string('attachment')->nullable();
            $table->mediumText('message_content')->nullable();
            $table->string('statut')->nullable();
            $table->string('canal')->nullable();
            $table->string('agribusiness_id')->index()->nullable();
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
        Schema::dropIfExists('reclamations');
    }
}
