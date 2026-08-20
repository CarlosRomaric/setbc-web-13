<?php

namespace App\Http\Livewire\ManualUser;

use App\Support\UserManualAccess;

/**
 * ============================================================================
 *  LA GARDE D'ACCÈS AUX GUIDES UTILISATEUR
 * ============================================================================
 *
 * ⚠️ LE PIÈGE QUE CE TRAIT DÉSAMORCE, ET IL N'EST PAS ÉVIDENT.
 *
 * Un composant Livewire n'est pas un morceau de page : c'est un point d'entrée
 * réseau à part entière. Chaque frappe dans la recherche, chaque clic sur un
 * en-tête déclenche une requête vers /livewire/message qui appelle directement
 * la méthode du composant — SANS repasser par la route du contrôleur, donc sans
 * son abort_unless. Protéger UserManualController ne protège QUE l'ouverture de
 * la page ; quelqu'un qui sait fabriquer la requête obtient ensuite la liste
 * sans jamais avoir ouvert l'écran.
 *
 * Le trait ne porte plus qu'une garde depuis que le module se limite à la
 * consultation (les fichiers sont déposés sur le serveur, pas envoyés depuis le
 * navigateur). Il reste malgré tout : c'est ici que le rappel ci-dessus est
 * écrit, et c'est ici qu'une seconde garde viendrait se poser si un second geste
 * apparaissait.
 */
trait AuthorizesManualUser
{
    /** Refuse (403) qui n'a pas la permission de consulter les guides. */
    protected function authorizeViewer(): void
    {
        abort_unless(UserManualAccess::canConsult(auth()->user()), 403);
    }
}
