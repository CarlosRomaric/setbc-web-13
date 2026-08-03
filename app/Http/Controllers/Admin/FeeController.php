<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\FeeAccess;

/**
 * ============================================================================
 *  GESTION DU BARÈME DES FRAIS
 * ============================================================================
 *
 * L'écran où un gestionnaire saisit les frais que l'application mobile affichera
 * au délégué et au producteur. Le contrôleur ne fait qu'ouvrir la page ; tout le
 * travail vit dans deux composants Livewire : la LISTE (Fee\FeeTable, un
 * DataTableComponent bâti sur le même socle qu'AdgTable) et le FORMULAIRE en
 * popup (Fee\CreateFee).
 *
 * ⚠️ La porte est ici ET dans les composants : le contrôleur protège l'ACCÈS à la
 * page, mais un composant Livewire reçoit ensuite ses propres requêtes (clics sur
 * « Enregistrer », « Supprimer »…) sans repasser par cette route. Chacun doit donc
 * revérifier la permission — voir AuthorizesFeeManagement.
 */
class FeeController extends Controller
{
    public function index()
    {
        abort_unless(FeeAccess::canManage(auth()->user()), 403);

        return view('backend.fee.index');
    }
}
