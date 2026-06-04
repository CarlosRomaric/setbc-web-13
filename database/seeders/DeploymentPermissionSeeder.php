<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class DeploymentPermissionSeeder extends Seeder
{
    public function run()
    {
        $permission = Permission::firstOrCreate(['name' => 'DEPLOYMENT LOGS'], [
            'name' => 'DEPLOYMENT LOGS',
        ]);

        $developerRole = Role::where('name', 'DEVELOPER')->first();

        if ($developerRole && !$developerRole->permissions()->where('permission_id', $permission->id)->exists()) {
            $developerRole->permissions()->attach($permission->id);
            $this->command->info('DEPLOYMENT LOGS permission assigned to DEVELOPER role.');
        }

        $this->command->info('Deployment permission seeded successfully.');
    }
}
