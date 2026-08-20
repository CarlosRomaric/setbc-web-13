<?php

namespace App\Http\Livewire\ManualUser;

use App\Support\UserManualAccess;

/**
 * ============================================================================
 *  LES GARDES D'ACCÈS AUX GUIDES UTILISATEUR (partagées)
 * ============================================================================
 *
 * ⚠️ LE PIÈGE QUE CE TRAIT DÉSAMORCE, ET IL N'EST PAS ÉVIDENT.
 *
 * Un composant Livewire n'est pas un morceau de page : c'est un point d'entrée
 * réseau à part entière. Chaque clic déclenche une requête vers /livewire/message
 * qui appelle directement la méthode du composant — SANS repasser par la route du
 * contrôleur, donc sans son abort_unless. Protéger UserManualController ne protège
 * QUE l'ouverture de la page ; quelqu'un qui sait fabriquer la requête appelle
 * ensuite « performDelete » sans jamais avoir ouvert l'écran.
 *
 * Et masquer un bouton dans une vue ne protège rien non plus : c'est un confort
 * d'affichage. Les deux vont ensemble — le bouton caché pour ne pas proposer ce
 * qui sera refusé, la garde serveur pour que le refus ait réellement lieu.
 *
 * Chaque composant reverrouille donc de son côté. Ils partagent ce trait plutôt
 * que de recopier les gardes : deux copies finissent toujours par diverger, et
 * celle qu'on oublie de mettre à jour est justement celle qui laisse passer.
 *
 * Une garde par geste, comme les permissions (voir UserManualAccess).
 */
trait AuthorizesManualUser
{
    /** Refuse (403) qui n'a aucune des quatre permissions du module. */
    protected function authorizeViewer(): void
    {
        abort_unless(UserManualAccess::canView(auth()->user()), 403);
    }

    /** Refuse (403) qui n'a pas le droit de déposer un nouveau guide. */
    protected function authorizeCreator(): void
    {
        abort_unless(UserManualAccess::canCreate(auth()->user()), 403);
    }

    /** Refuse (403) qui n'a pas le droit de corriger une fiche existante. */
    protected function authorizeEditor(): void
    {
        abort_unless(UserManualAccess::canEdit(auth()->user()), 403);
    }

    /** Refuse (403) qui n'a pas le droit de retirer un guide. */
    protected function authorizeDeleter(): void
    {
        abort_unless(UserManualAccess::canDelete(auth()->user()), 403);
    }
}
