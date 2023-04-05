<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Created by PhpStorm.
 * User: salioudiabate
 * Date: 07/02/2022
 * Time: 16:56
 */

class UsersTableSeeder extends Seeder
{
    public function run()
    {
        $this->createAdminUser();
    }

    private function createAdminUser()
    {
        $user = User::create([
            'lastname' => 'EHUI',
            'firstname' => 'Jean Delmas',
            'email' => 'developer@ccc.com',
            'phone' => '0707070707',
            'username' => 'developer',
            'password' => bcrypt('123panelys'),
            'type' => 'AUTRES'
        ]);

        $user->roles()->sync(Role::whereName('DEVELOPER')->first()->id);
    }
}
