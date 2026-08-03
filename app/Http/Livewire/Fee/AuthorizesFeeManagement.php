<?php

namespace App\Http\Livewire\Fee;

use App\Support\FeeAccess;

/**
 * ============================================================================
 *  LA GARDE D'ACCÈS AUX FRAIS (partagée)
 * ============================================================================
 *
 * Les deux composants Livewire — la table (FeeTable) et le popup de saisie
 * (CreateFee) — reçoivent leurs requêtes SANS repasser par la route du
 * contrôleur. Chacun doit donc revérifier l'accès avant d'écrire.
 *
 * Ils partagent ce trait plutôt que de recopier la garde : c'est le même piège
 * que pour le guide interactif (voir Guide\AuthorizesGuideManagement), et la même
 * parade.
 */
trait AuthorizesFeeManagement
{
    /** Refuse (403) tout utilisateur sans la permission de gestion des frais. */
    protected function authorizeManager(): void
    {
        abort_unless(FeeAccess::canManage(auth()->user()), 403);
    }
}
