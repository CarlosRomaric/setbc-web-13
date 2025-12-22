<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->index('phone', 'idx_users_phone');
            $table->index('lastname', 'idx_users_lastname');
            $table->index('firstname', 'idx_users_firstname');
            $table->index('email', 'idx_users_email');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('idx_users_phone');
            $table->dropIndex('idx_users_lastname');
            $table->dropIndex('idx_users_firstname');
            $table->dropIndex('idx_users_email');
        });
    }
};