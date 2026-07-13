<?php

namespace App\Services\Auth\Rules;

use App\Models\User;
use App\Services\Auth\LoginDenial;
use App\Services\Auth\LoginRule;

/** Refuse l'accès si le compte utilisateur lui-même est désactivé. */
class DeactivatedAccountRule implements LoginRule
{
    // Le double espace après la virgule est celui du message historique : conservé
    // tel quel pour ne pas modifier ce que voit l'utilisateur.
    public const MESSAGE = 'Votre compte a été désactivé,  merci de vous renseigner auprès de votre coopérative';

    public function denialFor(User $user): ?LoginDenial
    {
        if ($user->is_active == 0) {
            return LoginDenial::halting(self::MESSAGE);
        }

        return null;
    }
}
