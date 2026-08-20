<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\UserManualAccess;

/**
 * ============================================================================
 *  L'ÉCRAN DES GUIDES UTILISATEUR (PDF)
 * ============================================================================
 *
 * La page qui liste les manuels au format PDF mis à disposition des
 * utilisateurs. Le contrôleur ne fait qu'une chose : ouvrir la page, après
 * avoir vérifié le droit d'entrer.
 *
 * ⚠️ La porte est ici ET dans les composants Livewire qui viendront ensuite
 * (le tableau, le formulaire de dépôt). Le contrôleur protège l'ACCÈS à la
 * page ; mais un composant Livewire reçoit ses propres requêtes (clic sur
 * « Déposer », « Supprimer »…) SANS repasser par cette route. Chacun devra donc
 * revérifier la permission de son côté, via UserManualAccess.
 */
class UserManualController extends Controller
{
    public function index()
    {
        // Consulter OU gérer suffit pour entrer ; c'est ce que fait canView.
        // Les boutons d'action, eux, seront gassés séparément par canManage.
        abort_unless(UserManualAccess::canView(auth()->user()), 403);

        return view('backend.user-manual.index');
    }
}
