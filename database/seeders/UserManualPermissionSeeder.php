<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\UserManualAccess;
use Illuminate\Database\Seeder;

/**
 * ============================================================================
 *  LES PERMISSIONS DU MODULE « GUIDE UTILISATEUR »
 * ============================================================================
 *
 * Crée les deux permissions du module et les rattache aux rôles qui doivent les
 * avoir au déploiement :
 *
 *   MANUEL UTILISATEUR CONSULTATION -> le lien du menu + la page + le téléchargement
 *       rôles : DEVELOPER, ADMINISTRATEUR
 *   MANUEL UTILISATEUR GESTION      -> déposer, remplacer, supprimer un PDF
 *       rôles : DEVELOPER, ADMINISTRATEUR
 *
 * Volontairement RESTREINT au départ. La consultation a vocation à être ouverte
 * bien plus largement (coopératives, ADG, délégués…), mais c'est une décision
 * d'administration, pas de développement : elle se prend dans l'écran de gestion
 * des rôles, sans redéploiement. C'est justement l'intérêt de passer par une
 * permission plutôt que par un rôle écrit en dur.
 *
 * ⚠️ CE SEEDER DOIT ÊTRE PASSÉ SUR CHAQUE ENVIRONNEMENT (local, QA, production).
 * Les permissions vivent en BASE, elles ne se déploient pas avec le code. Tant
 * qu'une permission n'existe pas dans la table `permissions` d'un environnement,
 * son Gate n'existe pas et le lien du menu reste invisible POUR TOUT LE MONDE,
 * administrateurs compris — sans aucune erreur à l'écran. Ce scénario s'est déjà
 * produit trois fois sur ce projet (COOPERATIVES ACTIVES, FRAIS GESTION,
 * GUIDE CONSULTATION) ; on ne s'y laisse pas prendre une quatrième.
 *
 * Idempotent (firstOrCreate + syncWithoutDetaching) : on peut le relancer sans
 * créer de doublon ni détacher ce qu'un administrateur aurait ajouté à la main.
 *
 *     php artisan db:seed --class=UserManualPermissionSeeder
 */
class UserManualPermissionSeeder extends Seeder
{
    public function run()
    {
        // whereIn plutôt qu'une boucle de findOrFail : si un de ces rôles
        // n'existe pas sur l'environnement, le seeder rattache les autres au
        // lieu d'échouer à mi-parcours.
        $roleIds = Role::whereIn('name', ['DEVELOPER', 'ADMINISTRATEUR'])->pluck('id')->all();

        foreach ([UserManualAccess::PERMISSION_CONSULT, UserManualAccess::PERMISSION_MANAGE] as $name) {
            $permission = Permission::firstOrCreate(['name' => $name], ['name' => $name]);

            if (! empty($roleIds)) {
                $permission->roles()->syncWithoutDetaching($roleIds);
            }
        }

        $this->command->info('User manual permissions seeded successfully.');
    }
}
