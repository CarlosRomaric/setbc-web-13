<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait CreatesPayoutTestSchema
{
    /**
     * La suite complète de migrations ne passe pas sur SQLite (certaines migrations
     * sont MySQL-only) : on rejoue uniquement les migrations réelles nécessaires à
     * ces tests, plus des tables squelettes pour satisfaire les clés étrangères.
     */
    protected function createPayoutTestSchema(): void
    {
        Schema::dropIfExists('farmer_payouts');
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('users');
        Schema::dropIfExists('farmers');
        Schema::dropIfExists('buyers');
        Schema::dropIfExists('agribusinesses');

        Schema::create('agribusinesses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('buyers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        $migrations = [
            '2023_04_04_000005_create_farmers_table.php' => 'CreateFarmersTable',
            '2023_04_04_000008_create_users_table.php' => 'CreateUsersTable',
            '2023_04_04_000009_create_roles_table.php' => 'CreateRolesTable',
            '2023_04_04_000010_create_role_user_table.php' => 'CreateRoleUserTable',
            '2026_07_14_000001_create_farmer_payouts_table.php' => 'CreateFarmerPayoutsTable',
        ];

        foreach ($migrations as $file => $class) {
            require_once database_path('migrations/'.$file);
            (new $class())->up();
        }
    }
}
