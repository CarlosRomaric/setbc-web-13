<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateStorageUserTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('storage_user', function (Blueprint $table) {
            $table->uuid('storage_id')->index();
            $table->uuid('user_id')->index();
            $table->foreign('storage_id')->references('id')->on('storages');
            $table->foreign('user_id')->references('id')->on('users');
            $table->timestamps();

            $table->primary(['storage_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('storage_user');
    }
}
