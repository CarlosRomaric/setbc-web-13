<?php

namespace App\Http\Livewire\MobileMoneyFee;

use App\Support\MobileMoneyFeeAccess;

/**
 * ============================================================================
 *  LA GARDE D'ACCÈS AUX FRAIS MOBILE MONEY (partagée)
 * ============================================================================
 *
 * Les deux composants Livewire — la table (MobileMoneyFeeTable) et le popup de
 * saisie (CreateMobileMoneyFee) — reçoivent leurs requêtes SANS repasser par la
 * route du contrôleur. Chacun doit donc revérifier l'accès avant d'écrire.
 *
 * Ils partagent ce trait plutôt que de recopier la garde : c'est le même piège
 * que pour le guide interactif (voir Guide\AuthorizesGuideManagement), et la même
 * parade.
 */
trait AuthorizesMobileMoneyFeeManagement
{
    /** Refuse (403) tout utilisateur sans la permission de gestion des frais. */
    protected function authorizeManager(): void
    {
        abort_unless(MobileMoneyFeeAccess::canManage(auth()->user()), 403);
    }
}
