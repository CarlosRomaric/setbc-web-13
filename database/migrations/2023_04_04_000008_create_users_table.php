<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateUsersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference')->nullable();
            $table->string('lastname');
            $table->string('firstname');
            $table->string('username')->unique();
            $table->string('username_panelys')->nullable();
            $table->string('phone')->unique();
            $table->string('other_phone')->nullable();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('type');
            $table->rememberToken();

            $table->uuid('agribusiness_id')->index()->nullable();
            $table->foreign('agribusiness_id')
                ->references('id')
                ->on('agribusinesses')
                ->onDelete('cascade');

            $table->uuid('buyer_id')->index()->nullable();
            $table->foreign('buyer_id')
                ->references('id')
                ->on('buyers')
                ->onDelete('cascade');

        	$table->string('departement')->nullable();
        	$table->dateTime('last_password_change_date')->nullable();
        	$table->boolean('is_active')->default(false);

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
        Schema::dropIfExists('users');
    }
}
