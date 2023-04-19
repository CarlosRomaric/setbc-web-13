<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreatePermissionRoleTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('permission_role', function (Blueprint $table) {
            $table->uuid('permission_id')->index();
            $table->uuid('role_id')->index();
            $table->foreign('permission_id')->references('id')->on('permissions')->onDelete('cascade');;
            $table->foreign('role_id')->references('id')->on('roles')->onDelete('cascade');;
            $table->timestamps();

            $table->primary(['permission_id', 'role_id']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('permission_role');
    }
}
