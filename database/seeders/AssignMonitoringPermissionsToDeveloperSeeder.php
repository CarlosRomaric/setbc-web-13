<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Permission;
use Illuminate\Database\Seeder;

class AssignMonitoringPermissionsToDeveloperSeeder extends Seeder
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

        // Get monitoring permissions
        $monitoringPermissions = Permission::whereIn('name', [
            'MONITORING LISTE',
            'MONITORING DASHBOARD', 
            'MONITORING EXPORT'
        ])->get();

        if ($monitoringPermissions->isEmpty()) {
            $this->command->error('Monitoring permissions not found. Please run MonitoringPermissionsSeeder first.');
            return;
        }

        // Assign permissions to developer role
        foreach ($monitoringPermissions as $permission) {
            $developerRole->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $this->command->info('Successfully assigned monitoring permissions to DEVELOPER role.');
    }
}
