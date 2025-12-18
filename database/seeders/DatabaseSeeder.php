<?php

namespace Database\Seeders;

use Database\Seeders\Assign\AssignPermissionsToAdministratorSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * @return void
     */
    public function run()
    {
        $this->call(RolesTableSeeder::class);
        $this->call(PermissionsTableSeeder::class);
        $this->call(UsersTableSeeder::class);
        $this->call(AssignPermissionsToAdministratorSeeder::class);
        $this->call(YearsSeeder::class);
    }

}
