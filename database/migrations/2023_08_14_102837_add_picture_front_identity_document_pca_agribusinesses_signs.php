<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPictureFrontIdentityDocumentPcaAgribusinessesSigns extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('agribusinesses_signs', function (Blueprint $table) {
            $table->string('picture_front_identity_document_pca')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('agribusinesses_signs', function (Blueprint $table) {
            $table->dropColumn('picture_front_identity_document_pca');
        });
    }
}
