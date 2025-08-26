<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class MonitoringPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $permissions = [
            'MONITORING LISTE',
            'MONITORING DASHBOARD',
            'MONITORING EXPORT',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission], [
                'name' => $permission
            ]);
        }
    }
}
