<?php

namespace App\Http\Livewire\Guide;

use App\Support\GuideAudience;

/**
 * ============================================================================
 *  LA GARDE D'ACCÈS À LA GESTION DU GUIDE (partagée)
 * ============================================================================
 *
 * Les deux composants Livewire de gestion — le popup (CreateGuideQuestion) et la
 * table (GuideQuestionTable) — reçoivent leurs requêtes SANS repasser par la
 * route du contrôleur. Chacun doit donc revérifier l'accès avant d'écrire. Pour
 * n'avoir qu'UNE définition de « qui peut gérer le guide », les deux partagent
 * ce trait plutôt que de recopier la garde.
 *
 * L'accès est piloté par la permission GUIDE GESTION (voir GuideAudience) : un
 * admin décide quels rôles la reçoivent.
 */
trait AuthorizesGuideManagement
{
    /** Refuse (403) tout utilisateur sans la permission de gestion du guide. */
    protected function authorizeManager(): void
    {
        abort_unless(GuideAudience::canManage(auth()->user()), 403);
    }
}
