<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateOperationsDelegatesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('operations_delegates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('libelle')->nullable();
            $table->uuid('initiator_id')->nullable();
            $table->uuid('delegue_id')->nullable();
            $table->string('amount')->nullable();
            $table->timestamps();

            $table->foreign('initiator_id')
            ->references('id')
            ->on('users')
            ->onDelete('cascade');

            $table->foreign('delegue_id')
            ->references('id')
            ->on('users')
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
        Schema::dropIfExists('operations_delegates');
    }
}
