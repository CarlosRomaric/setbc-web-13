<?php

namespace App\Services\Auth;

use App\Models\User;

/**
 * Règle d'autorisation appliquée APRÈS que les identifiants ont été validés.
 *
 * Ajouter un motif de refus = ajouter une implémentation et l'enregistrer dans
 * AppServiceProvider ; LoginGuard et le contrôleur restent inchangés.
 */
interface LoginRule
{
    /**
     * Motif de refus pour cet utilisateur, ou null s'il a le droit de se connecter.
     */
    public function denialFor(User $user): ?LoginDenial;
}
