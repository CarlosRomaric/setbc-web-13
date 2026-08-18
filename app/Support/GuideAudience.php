<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * ============================================================================
 *  QUI VOIT QUOI DANS LE GUIDE
 * ============================================================================
 *
 * Le guide cible des PUBLICS (« COOPERATIVE », « ADG »). Mais un utilisateur
 * connecté n'a pas une étiquette « public » toute prête : il a des RÔLES. Cette
 * classe fait le pont entre les deux, à un seul endroit.
 *
 * Pourquoi ici, et pas dans le composant d'affichage ? Parce que la même
 * question — « à quels publics du guide cet utilisateur appartient-il ? » — est
 * posée à DEUX endroits : le volet d'affichage (pour filtrer les questions) et
 * le test. Une seule réponse, une seule règle, aucune divergence possible.
 *
 * La correspondance rôle -> public s'appuie sur les helpers existants du User
 * (UserRoleTrait), pour rester cohérent avec la façon dont TOUT le back-office
 * décide déjà « côté coopérative ou non » (voir backend/layouts/app.blade.php).
 *
 * ----------------------------------------------------------------------------
 * DEUX PORTES, DEUX PERMISSIONS
 * ----------------------------------------------------------------------------
 * L'ACCÈS (voir le volet, ouvrir la gestion) n'est plus décidé par le rôle en
 * dur mais par des PERMISSIONS, qu'un admin attribue aux rôles dans l'UI :
 *   - GUIDE CONSULTATION -> voir le volet « Besoin d'aide ? » ;
 *   - GUIDE GESTION      -> le lien + la page /guide + les écritures + l'aperçu.
 * Les publics (COOPERATIVE/ADG) continuent, eux, de décider QUELLES questions
 * s'affichent (forUser) : la permission ouvre la porte, le public choisit le
 * contenu. Le seeder GuidePermissionSeeder rattache d'office ces permissions
 * aux rôles qui voyaient déjà le guide, pour ne rien casser au déploiement.
 */
class GuideAudience
{
    /** Permission pour CONSULTER le volet d'aide. */
    public const PERMISSION_CONSULT = 'GUIDE CONSULTATION';

    /** Permission pour GÉRER le contenu (et le prévisualiser). */
    public const PERMISSION_MANAGE = 'GUIDE GESTION';

    /**
     * Les clés de public reconnues, telles que définies dans config/guide.php.
     *
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_keys(config('guide.audiences', []));
    }

    /**
     * Les publics auxquels appartient cet utilisateur.
     *
     * Un même utilisateur peut relever de plusieurs publics (rien ne l'interdit) ;
     * on renvoie donc un tableau. S'il est vide, l'utilisateur n'est pas un public
     * du guide (un délégué, un agent Panelys…) et le volet ne s'affichera pas.
     *
     * @return array<int, string>
     */
    public static function forUser(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        $audiences = [];

        // « Coopérative » = les administrateurs de coopérative (et leurs
        // superviseurs). Ce sont les profils qui gèrent une coopérative au
        // quotidien et à qui l'aide s'adresse en premier.
        if ($user->isAgribusinessAdmin() || $user->isAgribusinessAdminSupervieur()) {
            $audiences[] = 'COOPERATIVE';
        }

        // « ADG » = le rôle ADG, distinct dans l'application (le layout lui
        // réserve déjà un affichage à part).
        if ($user->isAgribusinessAdg()) {
            $audiences[] = 'ADG';
        }

        return $audiences;
    }

    /**
     * Cet utilisateur a-t-il droit au guide ? (au moins un public)
     */
    public static function isAudience(?User $user): bool
    {
        return self::forUser($user) !== [];
    }

    /**
     * Cet utilisateur peut-il GÉRER le contenu du guide ?
     *
     * C'est la porte du lien « Aide et assistance », de la page /guide et de chaque
     * écriture. Pilotée par la permission GUIDE GESTION (attribuée d'office au
     * rôle DEVELOPER par le seeder, mais qu'un admin peut donner à un autre rôle).
     */
    public static function canManage(?User $user): bool
    {
        return $user !== null && Gate::forUser($user)->allows(self::PERMISSION_MANAGE);
    }

    /**
     * Cet utilisateur peut-il PRÉVISUALISER le guide ?
     *
     * Le gestionnaire rédige le contenu : il doit pouvoir le voir tel que les
     * coopératives le verront, sans avoir à se connecter avec un compte
     * coopérative. En aperçu, il voit TOUTES les questions actives, tous publics
     * confondus — le volet le lui signale par un badge « Aperçu ». Prévisualiser,
     * c'est donc simplement pouvoir gérer.
     */
    public static function canPreview(?User $user): bool
    {
        return self::canManage($user);
    }

    /**
     * Doit-on afficher le volet à cet utilisateur ?
     *
     * Vrai s'il a la permission de CONSULTER (le cas normal : coopérative, ADG…)
     * OU s'il peut gérer le contenu (aperçu du rédacteur). Le public (forUser)
     * décidera ensuite QUELLES questions ; ici on décide seulement de la porte.
     */
    public static function canSee(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        return Gate::forUser($user)->allows(self::PERMISSION_CONSULT) || self::canPreview($user);
    }
}
