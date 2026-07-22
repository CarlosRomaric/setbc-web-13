<?php

namespace App\Support;

use App\Models\User;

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
 */
class GuideAudience
{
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
     * Cet utilisateur peut-il PRÉVISUALISER le guide ?
     *
     * Le DEVELOPER rédige le contenu (voir l'écran de gestion) : il doit pouvoir
     * le voir tel que les coopératives le verront, sans avoir à se connecter avec
     * un compte coopérative. En aperçu, il voit TOUTES les questions actives, tous
     * publics confondus — le volet le lui signale par un badge « Aperçu ».
     *
     * Ce n'est pas un public au sens strict (le DEVELOPER n'est ni coopérative ni
     * ADG) : c'est pour cela que la méthode est distincte de isAudience().
     */
    public static function canPreview(?User $user): bool
    {
        return $user !== null && $user->isDeveloper();
    }

    /**
     * Doit-on afficher le volet à cet utilisateur ? (vrai public OU aperçu)
     */
    public static function canSee(?User $user): bool
    {
        return self::isAudience($user) || self::canPreview($user);
    }
}
