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
            $table->string('initiator')->nullbale();
            $table->string('email')->index()->nullable();
            $table->string('phone')->index()->nullable();
            $table->string('reclamation_type')->index()->nullable();
            $table->string('description')->index()->nullable();
            $table->string('attachment')->index()->nullable();
            $table->string('message_content')->index()->nullable();
            $table->string('statut')->index()->nullable();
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
