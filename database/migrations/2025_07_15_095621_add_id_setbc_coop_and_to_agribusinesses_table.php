<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIdSetbcCoopAndToAgribusinessesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('agribusinesses', function (Blueprint $table) {
            $table->string('idSetbcCoop')->nullable()->after('status');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('agribusinesses', function (Blueprint $table) {
            $table->dropColumn('idSetbcCoop');
        });
    }
}
