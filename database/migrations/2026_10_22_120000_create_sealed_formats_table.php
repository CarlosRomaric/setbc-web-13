<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Models\SealedFormat;

class CreateSealedFormatsTable extends Migration
{
    public function up()
    {
        Schema::create('sealed_formats', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 64)->unique();
            $table->string('name', 100);
            $table->string('regex', 1000);
            $table->unsignedTinyInteger('length');
            $table->unsignedTinyInteger('prefix_length');
            $table->json('ranges');
            $table->timestamps();
        });

        Schema::table('sealed_format_authorizations', function (Blueprint $table) {
            $table->index('format', 'sealed_authorizations_format_index');
        });

        foreach (config('sealed-formats', []) as $code => $definition) {
            SealedFormat::create($definition + [
                'code' => $code,
                'name' => $code === 'order_year_country_sequence' ? 'Année de commande, pays et séquence' : str_replace('_', ' ', $code),
            ]);
        }
    }

    public function down()
    {
        Schema::table('sealed_format_authorizations', function (Blueprint $table) {
            $table->dropIndex('sealed_authorizations_format_index');
        });
        Schema::dropIfExists('sealed_formats');
    }
}
