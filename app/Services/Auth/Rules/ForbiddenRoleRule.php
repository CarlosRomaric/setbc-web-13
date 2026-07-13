<?php

namespace App\Services\Auth\Rules;

use App\Models\User;
use App\Services\Auth\LoginDenial;
use App\Services\Auth\LoginRule;

/**
 * Refuse l'accès à l'espace d'administration aux rôles de terrain, qui passent
 * par l'application mobile (délégué, pisteur, partenaire).
 */
class ForbiddenRoleRule implements LoginRule
{
    public const MESSAGE = 'Echec de connexion, vous n\'êtes pas autoriser à vous connecter à cet espace.';

    public function denialFor(User $user): ?LoginDenial
    {
        if ($user->isDelegue() || $user->isPisteur() || $user->isPartner()) {
            return LoginDenial::halting(self::MESSAGE);
        }

        return null;
    }
}
