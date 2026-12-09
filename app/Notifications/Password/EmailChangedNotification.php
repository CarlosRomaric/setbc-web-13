<?php

namespace App\Notifications\Password;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Prévient l'ANCIENNE adresse qu'elle vient d'être remplacée.
 *
 * Changer l'email d'un compte, c'est aussi changer l'adresse où arrive le lien
 * « mot de passe oublié ». Si ce n'est pas le titulaire qui l'a fait (session
 * restée ouverte, compte volé), ce message est sa seule chance de le savoir.
 * Il part donc vers l'ancienne adresse, pas vers la nouvelle.
 */
class EmailChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @var string */
    public $username;

    /** @var string */
    public $nouvelEmail;

    public function __construct(string $username, string $nouvelEmail)
    {
        $this->username = $username;
        $this->nouvelEmail = $nouvelEmail;
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        return (new MailMessage)
            ->subject('Votre adresse email SETBC a été modifiée')
            // Pas de from() explicite : l'expéditeur par défaut (mail.from) s'applique.
            ->greeting('Bonjour,')
            ->line('L\'adresse email du compte SETBC « ' . $this->username . ' » vient d\'être remplacée par : '
                . $this->nouvelEmail . '.')
            ->line('Cette adresse ne recevra plus les messages du compte, notamment les liens de réinitialisation '
                . 'du mot de passe.')
            ->line('Si vous n\'êtes pas à l\'origine de ce changement, contactez immédiatement le support SETBC.');
    }

    public function toArray($notifiable)
    {
        return [];
    }
}
