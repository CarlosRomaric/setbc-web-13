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
        Schema::table('farmers', function (Blueprint $table) {
            $table->index('phone', 'idx_farmers_phone');
            $table->index('lastname', 'idx_farmers_lastname');
            $table->index('firstname', 'idx_farmers_firstname');
            $table->index('residence', 'idx_farmers_residence');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('farmers', function (Blueprint $table) {
            $table->dropIndex('idx_farmers_phone');
            $table->dropIndex('idx_farmers_lastname');
            $table->dropIndex('idx_farmers_firstname');
            $table->dropIndex('idx_farmers_residence');
        });
    }
};