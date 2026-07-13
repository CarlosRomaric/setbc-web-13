<?php

namespace App\Services\Auth\Rules;

use App\Models\User;
use App\Services\Auth\LoginDenial;
use App\Services\Auth\LoginRule;

/** Refuse l'accès si la coopérative de rattachement est désactivée. */
class DisabledAgribusinessRule implements LoginRule
{
    public const MESSAGE = 'Votre compte a été désactivé, merci de vous renseigner auprès de votre coopérative.';

    public function denialFor(User $user): ?LoginDenial
    {
        if (isset($user->agribusiness) && $user->agribusiness->status == 0) {
            return LoginDenial::halting(self::MESSAGE);
        }

        return null;
    }
}
