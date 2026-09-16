<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  LES DROITS DU BACK-OFFICE DU CONSEIL
 * ============================================================================
 *
 * Deux gestes, et un seul objectif : que le profil CONSEIL ne puisse pas
 * ADMINISTRER ce qu'il vient CONSULTER.
 *
 *  1. **Créer la permission SIMBOX LISTE** et la donner aux seuls profils
 *     techniques. Les informations Simbox sont des données de cartes SIM de
 *     terminaux : elles n'ont aucun usage métier pour le Conseil.
 *
 *  2. **Retirer ADG EDITION au rôle CONSEIL.** Le Conseil ne doit pas pouvoir
 *     modifier ni désactiver le compte d'un gestionnaire de chargements.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ CE SEEDER DOIT ÊTRE PASSÉ SUR CHAQUE ENVIRONNEMENT
 * ----------------------------------------------------------------------------
 *
 * Les permissions vivent en BASE, elles ne se déploient pas avec le code. Tant
 * que « SIMBOX LISTE » n'existe pas dans la table `permissions` d'un
 * environnement, son Gate n'existe pas et `Gate::check()` répond FAUX pour TOUT
 * LE MONDE, développeurs compris — sans la moindre erreur à l'écran.
 *
 * ⚠️ **ET C'EST LE BON SENS DE L'ÉCHEC, ICI.** Un écran Simbox invisible faute
 * de seeder est un désagrément ; un écran Simbox visible parce que la permission
 * manque serait une régression de sécurité. Le contrôleur refuse donc l'accès
 * quand le droit n'est pas accordé, jamais l'inverse.
 *
 *     php artisan db:seed --class=BoCccPermissionSeeder
 *
 * Idempotent : firstOrCreate + syncWithoutDetaching pour l'ajout, detach ciblé
 * pour le retrait. On peut le relancer sans créer de doublon ni défaire ce qu'un
 * administrateur aurait ajouté à la main sur d'autres rôles.
 */
class BoCccPermissionSeeder extends Seeder
{
    /** Le droit de consulter les informations Simbox d'une délégation. */
    public const SIMBOX_LISTE = 'SIMBOX LISTE';

    /**
     * Les rôles qui gardent l'accès Simbox.
     *
     * ⚠️ Volontairement restreint aux profils TECHNIQUES. C'est une décision
     * d'administration, pas de développement : l'ouvrir à un autre rôle se fait
     * dans l'écran de gestion des rôles, sans redéploiement.
     */
    private const ROLES_SIMBOX = ['DEVELOPER', 'ADMINISTRATEUR', 'PANELYS'];

    /**
     * Les droits d'administration retirés au Conseil, avec le geste que chacun
     * autorise. Le Conseil consulte ; il n'administre pas les comptes.
     */
    private const DROITS_RETIRES_AU_CONSEIL = [
        // Modifier / Désactiver un gestionnaire de chargements.
        'ADG EDITION',
        'ADG AJOUT',
        'ADG SUPPRESSION',
    ];

    public function run()
    {
        $this->accorderSimbox();
        $this->garantirLAccesTechniqueAuxAdg();
        $this->retirerLesDroitsDAdministrationAuConseil();

        $this->command->info('Droits du back-office Conseil appliqués.');
    }

    private function accorderSimbox(): void
    {
        $permission = Permission::firstOrCreate(
            ['name' => self::SIMBOX_LISTE],
            ['name' => self::SIMBOX_LISTE]
        );

        $this->rattacher($permission, self::ROLES_SIMBOX);
    }

    /**
     * ============================================================================
     *  ⚠️ LES IDENTIFIANTS SONT CONVERTIS EN CHAÎNES, ET CE N'EST PAS DÉCORATIF
     * ============================================================================
     *
     * `pluck('id')` d'un modèle Eloquent rend des OBJETS Uuid, pas des chaînes.
     * Or syncWithoutDetaching() s'en sert comme CLÉS DE TABLEAU — et PHP refuse
     * un objet en clé :
     *
     *     TypeError: Cannot access offset of type Ramsey\Uuid\Lazy\LazyUuidFromString
     *
     * L'erreur ne se produit qu'à l'exécution du seeder, sur un environnement
     * réel. C'est le genre de défaut qui passe la relecture et tombe au
     * déploiement.
     *
     * ⚠️ whereIn plutôt qu'une boucle de findOrFail : si l'un de ces rôles
     * n'existe pas sur l'environnement, on rattache les autres au lieu d'échouer
     * à mi-parcours.
     *
     * @param string[] $noms
     */
    private function rattacher(Permission $permission, array $noms): void
    {
        $roleIds = Role::whereIn('name', $noms)
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        if (! empty($roleIds)) {
            $permission->roles()->syncWithoutDetaching($roleIds);
        }
    }

    /**
     * ============================================================================
     *  ⚠️ LE DÉVELOPPEUR DOIT GARDER LA MAIN SUR LES GESTIONNAIRES DE CHARGEMENTS
     * ============================================================================
     *
     * UserController::refuserSiInterdit() exige désormais « ADG EDITION » — et
     * RIEN D'AUTRE — pour activer, désactiver ou modifier un compte ADG. Pas
     * d'équivalence avec « USER EDITION » : c'est ce qui rend le retrait du droit
     * au Conseil réellement efficace, ce droit-là étant très largement distribué.
     *
     * Conséquence mesurée sur la base de développement : le rôle DEVELOPER ne
     * porte QUE « USER EDITION ». Sans cette ligne, le correctif de sécurité lui
     * couperait un accès qu'il a aujourd'hui — une régression déguisée en
     * durcissement.
     *
     * ⚠️ PANELYS n'y figure pas : c'est un profil d'intégration, pas
     * d'administration des comptes. Si ce périmètre devait changer, c'est une
     * décision d'administration — elle se prend dans l'écran des rôles.
     */
    private function garantirLAccesTechniqueAuxAdg(): void
    {
        $permission = Permission::where('name', 'ADG EDITION')->first();

        if ($permission === null) {
            return;
        }

        $this->rattacher($permission, ['DEVELOPER', 'ADMINISTRATEUR']);
    }

    /**
     * ⚠️ ON DÉTACHE, ON NE SUPPRIME PAS LA PERMISSION.
     *
     * « ADG EDITION » reste indispensable aux profils qui administrent
     * réellement les gestionnaires de chargements. La supprimer retirerait le
     * droit à TOUT LE MONDE — exactement ce que la demande interdit (« ne pas
     * supprimer ces fonctionnalités pour les profils actuellement autorisés »).
     *
     * ⚠️ Le rôle CONSEIL peut ne pas exister sur un environnement donné : la
     * base de développement n'en a aucun, le Conseil y étant identifié par la
     * colonne `users.type`. Le seeder ne doit pas échouer pour autant.
     */
    private function retirerLesDroitsDAdministrationAuConseil(): void
    {
        $conseil = Role::where('name', 'CONSEIL')->first();

        if ($conseil === null) {
            $this->command->warn(
                'Rôle CONSEIL absent de cet environnement : aucun droit à retirer. '
                . 'Vérifier en production que le rôle existe bien sous ce nom.'
            );

            return;
        }

        $permissionIds = Permission::whereIn('name', self::DROITS_RETIRES_AU_CONSEIL)->pluck('id')->all();

        if (empty($permissionIds)) {
            return;
        }

        // detach() n'existe pas dans ce sens de la relation selon les versions :
        // on écrit la suppression du pivot, qui ne dépend d'aucune convention.
        DB::table('permission_role')
            ->where('role_id', $conseil->id)
            ->whereIn('permission_id', $permissionIds)
            ->delete();
    }
}
