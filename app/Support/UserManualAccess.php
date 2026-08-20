<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * ============================================================================
 *  QUI PEUT LIRE ET QUI PEUT DÉPOSER LES GUIDES UTILISATEUR (PDF)
 * ============================================================================
 *
 * Le module « Guide utilisateur » met à disposition des manuels au format PDF :
 * un gestionnaire les dépose, les autres utilisateurs les consultent et les
 * téléchargent. Deux gestes très différents, donc DEUX permissions :
 *
 *   MANUEL UTILISATEUR CONSULTATION -> voir la liste, ouvrir/télécharger un PDF
 *   MANUEL UTILISATEUR GESTION      -> déposer, remplacer, supprimer un PDF
 *
 * La même question — « cet utilisateur a-t-il le droit ? » — sera posée à
 * plusieurs endroits (le contrôleur qui ouvre la page, le tableau Livewire, le
 * formulaire de dépôt). D'où cette classe : une seule définition, aucune
 * divergence possible entre eux.
 *
 * ⚠️ POURQUOI CES NOMS-LÀ, ET POURQUOI ILS NE CHANGERONT PLUS.
 *
 * Ces chaînes sont des IDENTIFIANTS : elles vivent dans la table `permissions`
 * de CHAQUE environnement (voir AuthServiceProvider, qui transforme chaque ligne
 * de cette table en capacité Gate). Les renommer ici sans les renommer en base
 * couperait l'accès à tout le monde en production, silencieusement — sans
 * erreur, sans message : le lien disparaîtrait, voilà tout.
 *
 * Elles disent « MANUEL » et non « GUIDE » exprès : il existe déjà un module
 * voisin, « Aide et assistance » (la FAQ), avec les permissions GUIDE
 * CONSULTATION / GUIDE GESTION. Quatre noms qui se ressemblent dans l'écran
 * d'assignation des rôles, c'est une erreur d'attribution qui attend son tour.
 * Le libellé affiché à l'écran, lui, reste bien « Guide utilisateur ».
 */
class UserManualAccess
{
    /** Permission pour consulter et télécharger les guides. */
    public const PERMISSION_CONSULT = 'MANUEL UTILISATEUR CONSULTATION';

    /** Permission pour déposer, remplacer et supprimer les guides. */
    public const PERMISSION_MANAGE = 'MANUEL UTILISATEUR GESTION';

    /**
     * Cet utilisateur peut-il OUVRIR l'écran des guides ?
     *
     * Gérer implique consulter : un gestionnaire qui n'aurait reçu que la
     * permission de dépôt doit tout de même voir l'écran, sinon il déposerait
     * à l'aveugle. On ne l'oblige donc pas à cumuler les deux permissions.
     */
    public static function canView(?User $user): bool
    {
        return self::canConsult($user) || self::canManage($user);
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
        return $user !== null && Gate::forUser($user)->allows(self::PERMISSION_CONSULT);
    }

    /** Cet utilisateur peut-il déposer, remplacer ou supprimer un guide ? */
    public static function canManage(?User $user): bool
    {
        return $user !== null && Gate::forUser($user)->allows(self::PERMISSION_MANAGE);
    }
}
