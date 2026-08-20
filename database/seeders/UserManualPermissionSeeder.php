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
 * Crée les quatre permissions du module et les rattache aux rôles qui doivent
 * les avoir au déploiement :
 *
 *   MANUEL UTILISATEUR CONSULTATION -> le lien du menu + la page + le téléchargement
 *   MANUEL UTILISATEUR AJOUT        -> le bouton « Déposer un guide »
 *   MANUEL UTILISATEUR EDITION      -> le bouton « Éditer »
 *   MANUEL UTILISATEUR SUPPRESSION  -> le bouton « Supprimer »
 *
 *       rôles au départ : DEVELOPER, ADMINISTRATEUR (les quatre)
 *
 * Volontairement RESTREINT au départ. La consultation a vocation à être ouverte
 * bien plus largement (coopératives, ADG, délégués…), mais c'est une décision
 * d'administration, pas de développement : elle se prend dans l'écran de gestion
 * des rôles, sans redéploiement. C'est justement l'intérêt de passer par des
 * permissions plutôt que par des rôles écrits en dur — et l'intérêt de les avoir
 * découpées : on peut confier le dépôt sans confier la suppression.
 *
 * ⚠️ CE SEEDER DOIT ÊTRE PASSÉ SUR CHAQUE ENVIRONNEMENT (local, QA, production).
 * Les permissions vivent en BASE, elles ne se déploient pas avec le code. Tant
 * qu'une permission n'existe pas dans la table `permissions` d'un environnement,
 * son Gate n'existe pas et le bouton correspondant reste invisible POUR TOUT LE
 * MONDE, administrateurs compris — sans aucune erreur à l'écran. Ce scénario
 * s'est déjà produit trois fois sur ce projet (COOPERATIVES ACTIVES,
 * FRAIS GESTION, GUIDE CONSULTATION) ; on ne s'y laisse pas prendre une
 * quatrième.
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

        // UserManualAccess::ALL est la SEULE liste des quatre noms. La recopier
        // ici la ferait diverger le jour où une cinquième apparaîtrait — et
        // c'est la permission oubliée par le seeder qui rend un bouton
        // définitivement invisible sur un environnement.
        foreach (UserManualAccess::ALL as $name) {
            $permission = Permission::firstOrCreate(['name' => $name], ['name' => $name]);

            if (! empty($roleIds)) {
                $permission->roles()->syncWithoutDetaching($roleIds);
            }
        }

        $this->command->info('User manual permissions seeded successfully.');
    }
}
