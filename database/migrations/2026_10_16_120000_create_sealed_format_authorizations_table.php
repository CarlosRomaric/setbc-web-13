<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSealedFormatAuthorizationsTable extends Migration
{
    public function up()
    {
        Schema::create('sealed_format_authorizations', function (Blueprint $table) {
            $table->bigIncrements('id');
            // char(36), et pas uuid() : sur SQL Server, uuid() crée un
            // « uniqueidentifier », alors que agribusinesses.id est un
            // nchar(36). SQL Server refuse une clé étrangère entre deux types
            // différents (erreur constatée en QA). char() devient nchar sous
            // SQL Server : le même type que la colonne référencée.
            $table->char('agribusiness_id', 36);
            $table->string('format', 64);
            $table->unique(['agribusiness_id', 'format']);
            $table->foreign('agribusiness_id')->references('id')->on('agribusinesses')->onDelete('cascade');
        });
    }

    public function down()
    {
        Schema::dropIfExists('sealed_format_authorizations');
    }
}
