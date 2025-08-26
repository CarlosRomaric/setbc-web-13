<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Permission;
use Illuminate\Database\Seeder;

class AssignTpePermissionsToDeveloperSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        // Get the developer role
        $developerRole = Role::where('name', 'DEVELOPER')->first();
        
        if (!$developerRole) {
            $this->command->error('Developer role not found. Please ensure the role exists.');
            return;
        }

        // Get TPE permissions
        $tpePermissions = Permission::whereIn('name', ['TPE LISTE', 'TPE DETAIL'])->get();

        if ($tpePermissions->isEmpty()) {
            $this->command->error('TPE permissions not found. Please run TpePermissionSeeder first.');
            return;
        }

        // Assign permissions to developer role
        foreach ($tpePermissions as $permission) {
            if (!$developerRole->permissions()->where('permission_id', $permission->id)->exists()) {
                $developerRole->permissions()->attach($permission->id);
                $this->command->info("Permission '{$permission->name}' assigned to DEVELOPER role.");
            } else {
                $this->command->info("Permission '{$permission->name}' already assigned to DEVELOPER role.");
            }
        }

        $this->command->info('TPE permissions have been assigned to DEVELOPER role successfully.');
    }
}