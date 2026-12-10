<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Prévient le titulaire du compte qu'un second facteur vient d'être activé ou
 * réinitialisé. C'est la parade à l'inscription par un tiers qui aurait volé le
 * mot de passe avant que le titulaire ne s'inscrive lui-même.
 */
class TwoFactorChangedNotification extends Notification
{
    use Queueable;

    private string $event;

    private ?string $ip;

    public function __construct(string $event, ?string $ip = null)
    {
        $this->event = $event;
        $this->ip = $ip;
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $quoi = [
            'enabled' => 'Un second facteur (application d\'authentification) vient d\'être activé sur votre compte SETBC.',
            'reset' => 'Le second facteur de votre compte SETBC vient d\'être réinitialisé par un administrateur. Il vous sera demandé de l\'enregistrer à nouveau à votre prochaine connexion à l\'administration.',
            'locked' => 'Trop de codes erronés ont été saisis sur votre compte SETBC : la saisie est bloquée pendant une heure. Votre mot de passe est probablement connu d\'un tiers : changez-le.',
        ][$this->event] ?? 'Le second facteur de votre compte SETBC a changé.';

        $mail = (new MailMessage())
            ->subject('SETBC : second facteur de votre compte')
            ->greeting('Bonjour,')
            ->line($quoi)
            ->line('Date : ' . now()->format('d/m/Y H:i'));

        if ($this->ip) {
            $mail->line('Adresse IP : ' . $this->ip);
        }

        return $mail->line('Si vous n\'êtes pas à l\'origine de cette opération, prévenez immédiatement l\'équipe technique.');
    }
}
