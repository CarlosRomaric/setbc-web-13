<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RolesTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $roles = [
            'ADMINISTRATEUR', // CCC
            'PANELYS',
            'DEVELOPER',
            'ADMIN. COOPERATIVE',
            'ADMIN. ACHETEUR',
            'PISTEUR',
            'DELEGUE',
            'MAGASINIER',
        	'PARTNER',
        ];

        foreach ($roles as $role) {
            Role::create([
                'name' => $role
            ]);
        }
    }
}
