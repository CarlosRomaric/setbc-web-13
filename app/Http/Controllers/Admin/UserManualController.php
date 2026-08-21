<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\UserManualAccess;

/**
 * ============================================================================
 *  L'ÉCRAN DES GUIDES UTILISATEUR (PDF)
 * ============================================================================
 *
 * La page qui liste les manuels PDF déposés sur le serveur. Le contrôleur ne
 * fait qu'une chose : ouvrir la page, après avoir vérifié le droit d'entrer.
 *
 * ⚠️ IL N'Y A PLUS DE ROUTE DE TÉLÉCHARGEMENT, ET C'EST UNE CONSÉQUENCE DIRECTE
 * DU CHOIX DE DÉPÔT. Les fichiers vivent dans la racine web (public/guides) :
 * le navigateur y accède par leur URL, sans passer par l'application. Une route
 * gardée n'aurait servi à rien — le fichier resterait joignable à côté.
 *
 * Ce qu'il faut en retenir : la permission MANUEL UTILISATEUR CONSULTATION
 * masque le LIEN, pas le DOCUMENT. Voir UserManualLibrary pour ce que ça
 * implique sur le contenu qu'on dépose dans ce dossier.
 */
class UserManualController extends Controller
{
    public function index()
    {
        abort_unless(UserManualAccess::canConsult(auth()->user()), 403);

        return view('backend.user-manual.index');
    }
}
