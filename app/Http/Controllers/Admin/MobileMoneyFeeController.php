<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\MobileMoneyFeeAccess;

/**
 * ============================================================================
 *  GESTION DE LA GRILLE DES FRAIS MOBILE MONEY
 * ============================================================================
 *
 * L'écran où un gestionnaire saisit les tarifs que l'application mobile affichera
 * au délégué et au producteur. Le contrôleur ne fait qu'ouvrir la page ; tout le
 * travail vit dans deux composants Livewire : la LISTE
 * (MobileMoneyFee\MobileMoneyFeeTable, un DataTableComponent bâti sur le même
 * socle qu'AdgTable) et le FORMULAIRE en popup (MobileMoneyFee\CreateMobileMoneyFee).
 *
 * ⚠️ La porte est ici ET dans les composants : le contrôleur protège l'ACCÈS à la
 * page, mais un composant Livewire reçoit ensuite ses propres requêtes (clics sur
 * « Enregistrer », « Supprimer »…) sans repasser par cette route. Chacun doit donc
 * revérifier la permission — voir AuthorizesMobileMoneyFeeManagement.
 */
class MobileMoneyFeeController extends Controller
{
    public function index()
    {
        abort_unless(MobileMoneyFeeAccess::canManage(auth()->user()), 403);

        return view('backend.mobile-money-fee.index');
    }
}
