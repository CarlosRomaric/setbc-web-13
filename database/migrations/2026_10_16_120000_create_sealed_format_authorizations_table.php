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
            $table->uuid('agribusiness_id');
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
