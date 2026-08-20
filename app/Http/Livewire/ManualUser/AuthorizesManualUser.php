<?php

namespace App\Http\Livewire\ManualUser;

use App\Support\UserManualAccess;

/**
 * ============================================================================
 *  LA GARDE D'ACCÈS AUX GUIDES UTILISATEUR (partagée)
 * ============================================================================
 *
 * ⚠️ LE PIÈGE QUE CE TRAIT DÉSAMORCE, ET IL N'EST PAS ÉVIDENT.
 *
 * Un composant Livewire n'est pas un morceau de page : c'est un point d'entrée
 * réseau à part entière. Chaque clic déclenche une requête vers /livewire/message
 * qui appelle directement la méthode du composant — SANS repasser par la route du
 * contrôleur, donc sans son abort_unless. Protéger UserManualController ne protège
 * QUE l'ouverture de la page ; quelqu'un qui sait fabriquer la requête appelle
 * ensuite « delete » sans jamais avoir ouvert l'écran.
 *
 * Chaque composant reverrouille donc de son côté. Ils partagent ce trait plutôt
 * que de recopier la garde : deux copies finissent toujours par diverger, et
 * celle qu'on oublie de mettre à jour est justement celle qui laisse passer.
 *
 * Deux gardes, parce qu'il y a deux droits :
 *   authorizeViewer  -> lire la liste, télécharger  (consultation OU gestion)
 *   authorizeManager -> déposer, supprimer          (gestion seulement)
 */
trait AuthorizesManualUser
{
    /** Refuse (403) qui n'a le droit ni de consulter ni de gérer. */
    protected function authorizeViewer(): void
    {
        abort_unless(UserManualAccess::canView(auth()->user()), 403);
    }

    /** Refuse (403) qui n'a pas le droit de déposer ou de supprimer. */
    protected function authorizeManager(): void
    {
        abort_unless(UserManualAccess::canManage(auth()->user()), 403);
    }
}
