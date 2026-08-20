<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\UserManualAccess;
use Illuminate\Database\Seeder;

/**
 * ============================================================================
 *  LA PERMISSION DU MODULE « GUIDE UTILISATEUR »
 * ============================================================================
 *
 * Crée la permission du module et la rattache aux rôles qui doivent l'avoir au
 * déploiement :
 *
 *   MANUEL UTILISATEUR CONSULTATION -> le lien du menu, la liste, « Consulter »
 *       rôles au départ : DEVELOPER, ADMINISTRATEUR
 *
 * Une seule permission, parce qu'il n'y a qu'un seul geste : les manuels sont
 * déposés dans un dossier du serveur, rien ne s'ajoute ni ne se supprime depuis
 * l'application.
 *
 * Volontairement RESTREINT au départ, mais la consultation a vocation à être
 * ouverte bien plus largement (coopératives, ADG, délégués…). C'est une décision
 * d'administration, pas de développement : elle se prend dans l'écran de gestion
 * des rôles, sans redéploiement.
 *
 * ⚠️ CE SEEDER DOIT ÊTRE PASSÉ SUR CHAQUE ENVIRONNEMENT (local, QA, production).
 * Les permissions vivent en BASE, elles ne se déploient pas avec le code. Tant
 * qu'elle n'existe pas dans la table `permissions` d'un environnement, son Gate
 * n'existe pas et le lien du menu reste invisible POUR TOUT LE MONDE,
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

        // UserManualAccess::ALL est la SEULE liste des noms de permission. La
        // recopier ici la ferait diverger le jour où une seconde apparaîtrait —
        // et c'est la permission oubliée par le seeder qui rend un écran
        // définitivement invisible sur un environnement.
        foreach (UserManualAccess::ALL as $name) {
            $permission = Permission::firstOrCreate(['name' => $name], ['name' => $name]);

            if (! empty($roleIds)) {
                $permission->roles()->syncWithoutDetaching($roleIds);
            }
        }

        $this->command->info('User manual permission seeded successfully.');
    }
}
