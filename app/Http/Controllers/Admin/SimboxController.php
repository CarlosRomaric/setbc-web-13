<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Delegation;
use Database\Seeders\BoCccPermissionSeeder;

/**
 * ============================================================================
 *  LES INFORMATIONS SIMBOX D'UNE DÉLÉGATION
 * ============================================================================
 *
 * ⚠️ **CE CONTRÔLEUR N'AVAIT AUCUN CONTRÔLE D'ACCÈS.** Pas de `authorize()`,
 * pas de vérification de rôle : l'écran était accessible à TOUT utilisateur
 * connecté qui en devinait l'adresse — « /simbox/{delegation} ». Le seul
 * obstacle était l'absence de lien dans le menu, ce qui n'est pas un obstacle.
 *
 * Ces données sont techniques (cartes SIM des terminaux) et sans usage métier
 * pour le Conseil. Elles sont désormais gardées par une permission.
 *
 * ⚠️ **MASQUER LE LIEN NE SUFFIT PAS, ET N'A JAMAIS SUFFI.** Le masquage dans
 * DelegationTable et ce `authorize()` sont DEUX gestes distincts : le premier
 * évite de proposer une porte fermée, le second ferme la porte. Ne jamais
 * retirer l'un en croyant que l'autre en tient lieu.
 */
class SimboxController extends Controller
{
    public function index(Delegation $delegation)
    {
        $this->authorize(BoCccPermissionSeeder::SIMBOX_LISTE);

        return view('backend.simbox.index')->with(['delegation' => $delegation]);
    }
}
