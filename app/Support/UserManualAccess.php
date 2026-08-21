<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * ============================================================================
 *  QUI PEUT VOIR LES GUIDES UTILISATEUR (PDF)
 * ============================================================================
 *
 * Le module « Guide utilisateur » présente des manuels PDF déposés dans un
 * dossier du serveur (voir UserManualLibrary). Rien ne s'ajoute, ne se modifie
 * ni ne se supprime depuis l'application : il n'y a donc QU'UN SEUL geste, et
 * qu'une seule permission.
 *
 *   MANUEL UTILISATEUR CONSULTATION -> le lien du menu, la liste, « Consulter »
 *
 * ⚠️ CE QUE CETTE PERMISSION GARDE EXACTEMENT — et ce qu'elle ne garde pas.
 *
 * Les PDF sont dans la racine web (public/guides) : le navigateur y accède
 * directement, sans passer par l'application. Cette permission masque donc le
 * LIEN, pas le DOCUMENT. Quelqu'un qui connaît l'adresse d'un fichier le
 * télécharge sans être connecté.
 *
 * C'est un choix assumé, pris parce que ces guides ont vocation à être
 * largement diffusés. Mais il faut le savoir avant de déposer dans ce dossier un
 * document qui, lui, ne devrait pas circuler : ce n'est pas l'endroit.
 *
 * ⚠️ POURQUOI CE NOM-LÀ, ET POURQUOI IL NE CHANGERA PLUS.
 *
 * Cette chaîne est un IDENTIFIANT : elle vit dans la table `permissions` de
 * CHAQUE environnement (voir AuthServiceProvider, qui transforme chaque ligne de
 * cette table en capacité Gate). La renommer ici sans la renommer en base
 * couperait l'accès à tout le monde en production, silencieusement — sans
 * erreur, sans message : le lien disparaîtrait, voilà tout.
 *
 * Elle dit « MANUEL » et non « GUIDE » exprès : il existe déjà un module voisin,
 * « Aide et assistance » (la FAQ), avec les permissions GUIDE CONSULTATION /
 * GUIDE GESTION. Des noms qui se ressemblent dans l'écran d'assignation des
 * rôles, c'est une erreur d'attribution qui attend son tour. Le libellé affiché
 * à l'écran, lui, reste bien « Guide utilisateur ».
 */
class UserManualAccess
{
    /** Permission pour voir la liste des guides et les ouvrir. */
    public const PERMISSION_CONSULT = 'MANUEL UTILISATEUR CONSULTATION';

    /**
     * Les permissions du module. Une seule aujourd'hui.
     *
     * On garde la constante malgré tout : le menu latéral et le seeder la
     * lisent, et le jour où une seconde apparaîtrait, il n'y aurait qu'un
     * endroit à modifier — pas trois listes écrites à la main qui divergent.
     */
    public const ALL = [
        self::PERMISSION_CONSULT,
    ];

    /**
     * Cet utilisateur peut-il ouvrir l'écran des guides ?
     *
     * Gate::forUser plutôt que Gate::allows : la question doit pouvoir être
     * posée sur un utilisateur donné (dans un test, par exemple), pas seulement
     * sur celui qui est connecté.
     *
     * Le garde contre l'utilisateur absent (null) n'est pas décoratif : les vues
     * appellent cette méthode avec auth()->user(), qui vaut null hors session —
     * sans lui, ce serait une erreur fatale de rendu.
     */
    public static function canConsult(?User $user): bool
    {
        return $user !== null && Gate::forUser($user)->allows(self::PERMISSION_CONSULT);
    }

    /**
     * Alias de canConsult, conservé parce qu'il se lit mieux là où la question
     * est « a-t-il le droit d'ENTRER ? » plutôt que « de LIRE ? ». Les deux
     * réponses sont la même tant qu'il n'y a qu'un seul geste possible.
     */
    public static function canView(?User $user): bool
    {
        return self::canConsult($user);
    }
}
