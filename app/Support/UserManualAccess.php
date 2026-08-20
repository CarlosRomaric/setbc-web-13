<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * ============================================================================
 *  QUI PEUT FAIRE QUOI SUR LES GUIDES UTILISATEUR (PDF)
 * ============================================================================
 *
 * Le module « Guide utilisateur » met à disposition des manuels au format PDF.
 * QUATRE gestes distincts, donc QUATRE permissions — le même découpage que les
 * autres écrans de l'application (USER LISTE / AJOUT / EDITION / SUPPRESSION) :
 *
 *   MANUEL UTILISATEUR CONSULTATION -> voir la liste, ouvrir/télécharger un PDF
 *   MANUEL UTILISATEUR AJOUT        -> déposer un nouveau guide
 *   MANUEL UTILISATEUR EDITION      -> corriger la fiche, remplacer le fichier
 *   MANUEL UTILISATEUR SUPPRESSION  -> retirer un guide (le PDF est effacé)
 *
 * POURQUOI SÉPARER, PLUTÔT QU'UN SEUL DROIT « GESTION ». Les trois gestes
 * d'écriture n'engagent pas la même chose. Déposer ajoute ; éditer remplace ;
 * supprimer efface le fichier du serveur, sans retour possible. Un découpage
 * unique obligerait à confier les trois à qui n'a besoin que du premier — et
 * c'est justement le troisième qu'on aurait voulu garder.
 *
 * La même question est posée à plusieurs endroits (le contrôleur qui ouvre la
 * page, le tableau Livewire, le formulaire de dépôt, les vues qui affichent ou
 * masquent un bouton). D'où cette classe : une seule définition, aucune
 * divergence possible entre eux.
 *
 * ⚠️ POURQUOI CES NOMS-LÀ, ET POURQUOI ILS NE CHANGERONT PLUS.
 *
 * Ces chaînes sont des IDENTIFIANTS : elles vivent dans la table `permissions`
 * de CHAQUE environnement (voir AuthServiceProvider, qui transforme chaque ligne
 * de cette table en capacité Gate). Les renommer ici sans les renommer en base
 * couperait l'accès à tout le monde en production, silencieusement — sans
 * erreur, sans message : le bouton disparaîtrait, voilà tout.
 *
 * Elles disent « MANUEL » et non « GUIDE » exprès : il existe déjà un module
 * voisin, « Aide et assistance » (la FAQ), avec les permissions GUIDE
 * CONSULTATION / GUIDE GESTION. Des noms qui se ressemblent dans l'écran
 * d'assignation des rôles, c'est une erreur d'attribution qui attend son tour.
 * Le libellé affiché à l'écran, lui, reste bien « Guide utilisateur ».
 */
class UserManualAccess
{
    /** Permission pour consulter et télécharger les guides. */
    public const PERMISSION_CONSULT = 'MANUEL UTILISATEUR CONSULTATION';

    /** Permission pour déposer un nouveau guide. */
    public const PERMISSION_CREATE = 'MANUEL UTILISATEUR AJOUT';

    /** Permission pour corriger la fiche d'un guide ou remplacer son fichier. */
    public const PERMISSION_EDIT = 'MANUEL UTILISATEUR EDITION';

    /** Permission pour retirer un guide — le PDF est effacé du serveur. */
    public const PERMISSION_DELETE = 'MANUEL UTILISATEUR SUPPRESSION';

    /** Les quatre, dans l'ordre où on les présente. Sert au menu latéral. */
    public const ALL = [
        self::PERMISSION_CONSULT,
        self::PERMISSION_CREATE,
        self::PERMISSION_EDIT,
        self::PERMISSION_DELETE,
    ];

    /**
     * Cet utilisateur peut-il OUVRIR l'écran des guides ?
     *
     * N'IMPORTE LAQUELLE des quatre permissions suffit. Un gestionnaire qui n'a
     * reçu que le droit de dépôt doit tout de même voir l'écran, sinon il
     * déposerait à l'aveugle, sans savoir ce qui est déjà en ligne. On ne
     * l'oblige donc pas à cumuler la consultation par-dessus.
     */
    public static function canView(?User $user): bool
    {
        return self::canConsult($user)
            || self::canCreate($user)
            || self::canEdit($user)
            || self::canDelete($user);
    }

    /**
     * Cet utilisateur peut-il consulter et télécharger les guides ?
     *
     * Gate::forUser plutôt que Gate::allows : la question doit pouvoir être
     * posée sur un utilisateur donné (dans un test, par exemple), pas seulement
     * sur celui qui est connecté.
     */
    public static function canConsult(?User $user): bool
    {
        return self::allows($user, self::PERMISSION_CONSULT);
    }

    /** Cet utilisateur peut-il déposer un nouveau guide ? */
    public static function canCreate(?User $user): bool
    {
        return self::allows($user, self::PERMISSION_CREATE);
    }

    /** Cet utilisateur peut-il corriger une fiche ou remplacer un fichier ? */
    public static function canEdit(?User $user): bool
    {
        return self::allows($user, self::PERMISSION_EDIT);
    }

    /** Cet utilisateur peut-il retirer un guide ? */
    public static function canDelete(?User $user): bool
    {
        return self::allows($user, self::PERMISSION_DELETE);
    }

    /**
     * Le seul endroit qui interroge réellement le Gate.
     *
     * Les quatre méthodes ci-dessus passent toutes par ici : le garde contre
     * l'utilisateur absent (null) n'existe donc qu'à UN endroit. Recopié quatre
     * fois, c'est la copie oubliée qui provoquerait l'erreur fatale — et les
     * vues appellent bien ces méthodes avec auth()->user(), qui vaut null hors
     * session.
     */
    private static function allows(?User $user, string $permission): bool
    {
        return $user !== null && Gate::forUser($user)->allows($permission);
    }
}
