<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddAppliesToAllToSealedFormatsTable extends Migration
{
    public function up()
    {
        Schema::table('sealed_formats', function (Blueprint $table) {
            // Règle valable pour toutes les coopératives, y compris celles créées plus tard,
            // sans ligne dans sealed_format_authorizations.
            $table->boolean('applies_to_all')->default(false);
        });
    }

    public function down()
    {
        Schema::table('sealed_formats', function (Blueprint $table) {
            $table->dropColumn('applies_to_all');
        });
    }
}
