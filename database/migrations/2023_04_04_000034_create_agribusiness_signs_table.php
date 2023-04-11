<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAgribusinessSignsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('agribusiness_signs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('matricule');
            $table->string('name');
            $table->string('sigle')->nullable();
            $table->string('delegation_id')->index()->nullable();
            $table->string('departement')->nullable();
            $table->string('name_pca')->nullable();
            $table->string('firstname_pca')->nullable();
            $table->string('phone_pca')->nullable();
            $table->string('email_pca')->nullable();
            $table->string('managerfistname')->nullable();
            $table->string('managerlastname')->nullable();
            $table->string('city')->nullable();
            $table->string('phone');
            $table->string('address');
            $table->string('area');
            $table->string('email');
            $table->string('photo_dfe')->nullabe();
            $table->string('photo_commercial_register')->nullabe();
            $table->string('delgue_number')->nullabe();
            $table->string('choice_bank')->nullabe();
            $table->string('picture_front_identity_document_manager')->nullabe();
            $table->string('picture_back_identity_document_manager')->nullabe();
            $table->string('portrait_photo_manager')->nullabe();
            $table->string('deleguelastname')->nullabe();
            $table->string('deleguefirstname')->nullabe();
            $table->string('deleguecontact')->nullabe();
            $table->string('delegueemail')->nullabe();
            $table->string('deleguecity')->nullabe();
            $table->string('deleguebirthdate')->nullabe();
            $table->string('deleguebirthplace')->nullabe();
            $table->string('picture_front_identity_document_focal_point')->nullabe();
            $table->string('picture_back_identity_document_focal_point')->nullabe();
            $table->string('sections_number')->nullabe();
            $table->string('producers_number')->nullabe();
            $table->string('producers_file')->index()->nullabe();
            $table->bigInteger('sub_prefecture_id')->index()->unsigned()->nullable();

            $table->foreign('sub_prefecture_id')
            ->references('id')
            ->on('sub_prefectures')
            ->onDelete('cascade');

            $table->foreign('delegation_id')
            ->references('id')
            ->on('delegations')
            ->onDelete('cascade');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('agribusiness_signs');
    }
}
