<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBackupsTable extends Migration
{
    public function up()
    {
        Schema::create('backups', function (Blueprint $table) {
            $table->char('id', 36)->primary();
            $table->char('user_id', 36)->nullable()->index();
            $table->char('agribusiness_id', 36)->nullable()->index();
            $table->char('delegation_id', 36)->nullable()->index();
            $table->string('label', 64);
            $table->string('filename');
            $table->string('device_serial', 128)->index();
            $table->string('file_path', 500);
            $table->bigInteger('file_size')->nullable();
            $table->string('file_hash', 64)->nullable();
            $table->timestamp('backed_up_at')->nullable();
            $table->timestamps();

            $table->index(['device_serial', 'created_at']);

            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->onDelete('set null');

            $table->foreign('agribusiness_id')
                ->references('id')
                ->on('agribusinesses');

            $table->foreign('delegation_id')
                ->references('id')
                ->on('delegations');
        });
    }

    public function down()
    {
        Schema::dropIfExists('backups');
    }
}
