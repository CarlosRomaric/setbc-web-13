<?php

namespace App\Services\Auth;

/**
 * Traduit le champ « login » polymorphe du formulaire en identifiants Auth.
 *
 * Numérique => téléphone, adresse valide => email, sinon => nom d'utilisateur.
 * Aucune dépendance à Request : testable unitairement, sans base ni HTTP.
 */
class CredentialResolver
{
    public function resolve(?string $login, ?string $password): array
    {
        if (is_numeric($login)) {
            return ['phone' => $login, 'password' => $password];
        }

        if (filter_var($login, FILTER_VALIDATE_EMAIL)) {
            return ['email' => $login, 'password' => $password];
        }

        return ['username' => $login, 'password' => $password];
    }
}
