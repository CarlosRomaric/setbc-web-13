<?php

namespace App\Services\Auth;

/**
 * Motif de refus de connexion renvoyé par une LoginRule.
 *
 * Un refus interrompt toujours la connexion : l'utilisateur est déconnecté et
 * renvoyé au formulaire avec ce message.
 */
class LoginDenial
{
    /** @var string */
    private $message;

    private function __construct(string $message)
    {
        $this->message = $message;
    }

    public static function halting(string $message): self
    {
        return new self($message);
    }

    public function message(): string
    {
        return $this->message;
    }
}
