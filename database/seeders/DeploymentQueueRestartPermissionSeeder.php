<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * ============================================================================
 *  LA PERMISSION QUI OUVRE LE REDEMARRAGE DES QUEUES
 * ============================================================================
 *
 * Elle est SEPAREE de « DEPLOYMENT LOGS », et ce n'est pas une precaution
 * decorative : lire l'historique des commits ne coute rien, couper les workers
 * de production arrete tous les envois de fichiers et de SMS en cours de route.
 * Deux pouvoirs tres differents ne doivent pas voyager sous le meme nom.
 *
 * ⚠️ LES PERMISSIONS VIVENT EN BASE, DONC PAR ENVIRONNEMENT. C'est precisement
 * ce qui permet de l'accorder en QA et de ne jamais la semer en production : le
 * bouton n'apparait pas, et l'action repond 403 meme appelee directement.
 *
 * Ce seeder n'est donc VOLONTAIREMENT PAS appele par DatabaseSeeder. On le lance
 * a la main, sur l'environnement choisi :
 *
 *      php artisan db:seed --class=DeploymentQueueRestartPermissionSeeder
 */
class DeploymentQueueRestartPermissionSeeder extends Seeder
{
    public function run()
    {
        $permission = Permission::firstOrCreate(
            ['name' => 'DEPLOYMENT QUEUE RESTART'],
            ['name' => 'DEPLOYMENT QUEUE RESTART']
        );

        $developerRole = Role::where('name', 'DEVELOPER')->first();

        if (! $developerRole) {
            $this->command->warn('Role DEVELOPER introuvable : permission creee, non attribuee.');

            return;
        }

        if (! $developerRole->permissions()->where('permission_id', $permission->id)->exists()) {
            $developerRole->permissions()->attach($permission->id);
            $this->command->info('DEPLOYMENT QUEUE RESTART attribuee au role DEVELOPER.');
        }

        $this->command->info('Permission de redemarrage des queues semee.');
    }
}
