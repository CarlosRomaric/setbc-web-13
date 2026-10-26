<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIsActiveToSealedFormatsTable extends Migration
{
    public function up()
    {
        Schema::table('sealed_formats', function (Blueprint $table) {
            $table->boolean('is_active')->default(true);
        });
    }

    public function down()
    {
        Schema::table('sealed_formats', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
}
