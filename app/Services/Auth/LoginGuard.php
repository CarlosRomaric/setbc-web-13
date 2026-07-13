<?php

namespace App\Services\Auth;

use App\Models\User;

/**
 * Applique les règles d'accès à l'espace d'administration, dans l'ordre, et
 * renvoie le PREMIER motif de refus rencontré.
 *
 * Le jeu de règles est injecté (voir AppServiceProvider) : le garde n'a aucune
 * connaissance des règles concrètes.
 */
class LoginGuard
{
    /** @var LoginRule[] */
    private $rules;

    /** @param LoginRule[] $rules */
    public function __construct(array $rules)
    {
        $this->rules = $rules;
    }

    public function denialFor(User $user): ?LoginDenial
    {
        foreach ($this->rules as $rule) {
            $denial = $rule->denialFor($user);

            if ($denial !== null) {
                return $denial;
            }
        }

        return null;
    }
}
