<?php

namespace App\Services\Auth;

/**
 * Motif de refus de connexion renvoyé par une LoginRule.
 *
 * Le drapeau « bloquant » existe pour reproduire à l'identique le comportement
 * historique de LoginController::login() : les règles de compte désactivé
 * interrompaient la connexion, alors que la règle de rôle interdit déconnectait
 * l'utilisateur sans interrompre le flux (appel à accessDenied() sans return).
 * Cette asymétrie est un bug : elle disparaîtra avec sa correction.
 */
class LoginDenial
{
    /** @var string */
    private $message;

    /** @var bool */
    private $haltsLogin;

    private function __construct(string $message, bool $haltsLogin)
    {
        $this->message = $message;
        $this->haltsLogin = $haltsLogin;
    }

    /** Refus qui interrompt la connexion et renvoie l'utilisateur au formulaire. */
    public static function halting(string $message): self
    {
        return new self($message, true);
    }

    /** Refus qui déconnecte l'utilisateur mais laisse le flux se poursuivre (bug historique). */
    public static function withoutHalting(string $message): self
    {
        return new self($message, false);
    }

    public function message(): string
    {
        return $this->message;
    }

    public function haltsLogin(): bool
    {
        return $this->haltsLogin;
    }
}
