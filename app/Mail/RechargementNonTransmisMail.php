<?php

namespace App\Mail;

use App\Models\Rechargement;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * ============================================================================
 *  « VOTRE DEMANDE EST ENREGISTRÉE, MAIS ELLE N'EST PAS PARTIE »
 * ============================================================================
 *
 * Cet email est la seule chose qui prévienne le responsable de la coopérative
 * qu'il a quelque chose à faire. Sans lui, une demande non transmise reste dans
 * l'historique sans que personne ne le sache : l'écran de confirmation est
 * fermé depuis longtemps, et rien ne distingue cette ligne des autres.
 *
 * ⚠️ CE MAILABLE N'EST PAS MIS EN FILE, ET C'EST VOLONTAIRE.
 * Les autres mailables du projet implémentent ShouldQueue. Celui-ci est envoyé
 * dans la foulée de la soumission, comme l'email interne qui part déjà du même
 * endroit. La raison est simple : il annonce un incident, et un incident annoncé
 * en différé par une file qui peut elle-même être à l'arrêt n'est pas annoncé.
 * Le jour où la soumission passera en tâche de fond, il suivra.
 */
class RechargementNonTransmisMail extends Mailable
{
    use Queueable, SerializesModels;

    public Rechargement $rechargement;

    /**
     * Le nom de la coopérative, résolu à la construction.
     *
     * Il n'est pas lu dans la vue depuis la relation : un email peut être rendu
     * à un moment où la relation n'est plus chargée, et une vue d'alerte qui
     * tombe en erreur prive l'utilisateur de la seule alerte qu'il recevra.
     */
    public string $cooperative;

    public string $demandeur;

    public function __construct(Rechargement $rechargement)
    {
        $this->rechargement = $rechargement;

        $cooperative = optional(optional($rechargement->user)->agribusiness);

        $this->cooperative = $cooperative->name ?: 'votre coopérative';
        $this->demandeur = $rechargement->autor ?: 'Madame, Monsieur';
    }

    public function build()
    {
        return $this->subject("Demande de rechargement non transmise — réf. {$this->rechargement->reference}")
            ->from(config('mail.from.address'), config('mail.from.name'))
            ->view('emails.others.rechargement-non-transmis');
    }
}
