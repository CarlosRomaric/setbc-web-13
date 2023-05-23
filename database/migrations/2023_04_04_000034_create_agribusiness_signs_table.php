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
            $table->string('photo_dfe')->nullable();
            $table->string('photo_commercial_register')->nullable();
            $table->string('delgue_number')->nullable();
            $table->string('choice_bank')->nullable();
            $table->string('picture_front_identity_document_manager')->nullable();
            $table->string('picture_back_identity_document_manager')->nullable();
            $table->string('portrait_photo_manager')->nullable();
            $table->string('deleguelastname')->nullable();
            $table->string('deleguefirstname')->nullable();
            $table->string('deleguecontact')->nullable();
            $table->string('delegueemail')->nullable();
            $table->string('deleguecity')->nullable();
            $table->string('deleguebirthdate')->nullable();
            $table->string('deleguebirthplace')->nullable();
            $table->string('picture_front_identity_document_focal_point')->nullable();
            $table->string('picture_back_identity_document_focal_point')->nullable();
            $table->string('sections_number')->nullable();
            $table->string('producers_number')->nullable();
            $table->string('producers_file')->index()->nullable();
            $table->string('certification_id')->nullable();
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
