<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class BackupPermissionSeeder extends Seeder
{
    public function run()
    {
        $permissions = [
            'BACKUP LISTE',
            'BACKUP DETAIL',
            'BACKUP SUPPRESSION',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission], [
                'name' => $permission,
            ]);
        }

        $developerRole = Role::where('name', 'DEVELOPER')->first();

        if ($developerRole) {
            $perms = Permission::whereIn('name', $permissions)->get();
            foreach ($perms as $permission) {
                if (!$developerRole->permissions()->where('permission_id', $permission->id)->exists()) {
                    $developerRole->permissions()->attach($permission->id);
                }
            }
            $this->command->info('Backup permissions assigned to DEVELOPER role.');
        }

        $this->command->info('Backup permissions seeded successfully.');
    }
}
