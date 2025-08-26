<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDeviceInfosTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('device_infos', function (Blueprint $table) {
            $table->char('id', 36)->primary();
            $table->char('user_id', 36)->nullable()->index();
            $table->char('agribusiness_id', 36)->nullable()->index();
            $table->char('delegation_id', 36)->nullable()->index();
            $table->string('device_model')->nullable();
            $table->string('device_serial_number')->nullable();
            $table->string('device_system')->nullable();
            $table->string('device_manufacturer')->nullable();
            $table->decimal('device_location_lat', 10, 8)->nullable();
            $table->decimal('device_location_long', 11, 8)->nullable();
            $table->decimal('location_precision', 8, 2)->nullable();
            $table->timestamp('device_date_time')->nullable();
            $table->string('device_time_zone')->nullable();
            $table->integer('device_battery_level')->nullable();
            $table->string('device_connextion_type')->nullable();
            $table->integer('device_signal_power')->nullable();
            $table->string('device_operators')->nullable();
            $table->json('device_phone_numbers')->nullable();
            $table->bigInteger('device_available_storage')->nullable();
            $table->bigInteger('device_total_storage')->nullable();
            $table->timestamps();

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

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('device_infos');
    }
}
