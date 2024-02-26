<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddDelegationAndLocalityToRechargementsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('rechargements', function (Blueprint $table) {
            $table->string('delegation_id')->nullable();
            $table->string('locality')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('rechargements', function (Blueprint $table) {
            $table->dropColumn('delegation_id')->nullable();
            $table->dropColumn('locality')->nullable();
        });
    }
}
