<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIndexCodeToSealedsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('sealeds', function (Blueprint $table) {
            $table->index('code', 'sealeds_code_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('sealeds', function (Blueprint $table) {
            $table->dropIndex('sealeds_code_index');
        });
    }
}
