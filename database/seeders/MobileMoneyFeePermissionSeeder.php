<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\MobileMoneyFeeAccess;
use Illuminate\Database\Seeder;

/**
 * ============================================================================
 *  LA PERMISSION DE GESTION DES FRAIS MOBILE MONEY
 * ============================================================================
 *
 * Crée la permission qui ouvre l'écran « Frais Mobile Money » et autorise les
 * écritures, puis la rattache aux rôles qui doivent l'avoir au déploiement.
 *
 *   FRAIS MOBILE MONEY GESTION -> le lien du menu + la page + les écritures
 *       rôles : DEVELOPER, ADMINISTRATEUR
 *
 * Volontairement RESTREINT au départ : ces tarifs s'affichent à des milliers de
 * producteurs, une valeur fausse engage la parole de la plateforme sur le
 * terrain. Un administrateur élargira dans l'écran de gestion des rôles s'il le
 * juge utile — c'est justement l'intérêt de passer par une permission plutôt que
 * par un rôle écrit en dur.
 *
 * Idempotent (firstOrCreate + syncWithoutDetaching) : on peut le relancer sans
 * créer de doublon ni détacher ce qu'un administrateur aurait ajouté à la main.
 *
 *     php artisan db:seed --class=MobileMoneyFeePermissionSeeder
 */
class MobileMoneyFeePermissionSeeder extends Seeder
{
    public function run()
    {
        $permission = Permission::firstOrCreate(
            ['name' => MobileMoneyFeeAccess::PERMISSION_MANAGE],
            ['name' => MobileMoneyFeeAccess::PERMISSION_MANAGE]
        );

        // whereIn plutôt qu'une boucle de findOrFail : si un de ces rôles n'existe
        // pas sur l'environnement, le seeder rattache les autres au lieu d'échouer.
        $roleIds = Role::whereIn('name', ['DEVELOPER', 'ADMINISTRATEUR'])->pluck('id')->all();

        if (! empty($roleIds)) {
            $permission->roles()->syncWithoutDetaching($roleIds);
        }

        $this->command->info('Mobile money fee permission seeded successfully.');
    }
}
