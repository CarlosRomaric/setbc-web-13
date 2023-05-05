<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPhonePcaToAgribusinessSigns extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('agribusiness_signs', function (Blueprint $table) {
            $table->string('phone_pca')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('agribusiness_signs', function (Blueprint $table) {
            $table->dropColumn('phone_pca');
        });
    }
}
