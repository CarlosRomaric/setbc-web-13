<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateMonitoringActivitiesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('monitoring_activities', function (Blueprint $table) {
            $table->id();
            $table->char('user_id', 36);
            $table->string('activity_type', 50);
            $table->json('activity_input')->nullable();
            $table->json('activity_output')->nullable();
            $table->enum('status', ['success', 'failed', 'pending'])->default('success');
            $table->string('departement')->nullable();
            $table->char('agribusiness_id', 36)->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
            
            // Essential indexes for performance
            $table->index(['user_id', 'created_at'], 'idx_user_date');
            $table->index(['activity_type', 'created_at'], 'idx_activity_date');
            $table->index('status', 'idx_status');
            $table->index('departement', 'idx_departement');
            
            // Foreign key constraint
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('agribusiness_id')->references('id')->on('agribusinesses')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('monitoring_activities');
    }
}
