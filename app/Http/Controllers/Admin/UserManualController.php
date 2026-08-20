<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UserManual;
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
        // N'IMPORTE LAQUELLE des quatre permissions du module suffit pour
        // entrer ; c'est ce que fait canView. Chaque BOUTON de l'écran est
        // ensuite gassé séparément par sa propre permission (AJOUT, EDITION,
        // SUPPRESSION) — voir la vue et les composants Livewire.
        abort_unless(UserManualAccess::canView(auth()->user()), 403);

        return view('backend.user-manual.index');
    }

    /**
     * Rend le PDF d'un guide.
     *
     * ⚠️ C'EST ICI QUE SE JOUE TOUTE LA CONFIDENTIALITÉ DU MODULE. Les fichiers
     * sont déposés sur un disque PRIVÉ (config/setbc.php -> user_manuals.disk,
     * « local » par défaut) : aucune URL ne mène directement à eux. Cette route
     * est le seul chemin, et elle vérifie le droit à chaque appel. Ranger les PDF
     * sur le disque « public » rendrait cette vérification décorative — le
     * fichier serait joignable par son adresse, permission ou pas.
     *
     * On exige seulement le droit de CONSULTATION (canView) : télécharger, c'est
     * lire, pas gérer.
     */
    public function download(UserManual $userManual)
    {
        abort_unless(UserManualAccess::canView(auth()->user()), 403);

        // Le fichier a pu disparaître du disque sans que la ligne bouge (ménage
        // manuel, restauration partielle). On répond 404, qui décrit la situation,
        // plutôt que de laisser remonter une erreur 500 illisible.
        abort_unless($userManual->fileExists(), 404);

        return $userManual->download();
    }
}
