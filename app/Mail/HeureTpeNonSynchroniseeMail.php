<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/**
 * ============================================================================
 *  « DATE ET HEURE DU TPE NON SYNCHRONISÉES »
 * ============================================================================
 *
 * Prévient l'équipe Push qu'un TPE a une horloge déréglée, pour qu'elle en
 * corrige le réglage. Envoyé par API\PushController::balance(), au plus une
 * fois par TPE et par jour.
 *
 * ⚠️ CE MAIL PART EN FILE D'ATTENTE (ShouldQueue), ET C'EST VOLONTAIRE.
 * Il était envoyé PENDANT la demande de solde du TPE. Quand le service d'envoi
 * (AWS SES) saturait, c'est la demande de solde elle-même qui échouait : le TPE
 * ne recevait pas son solde à cause d'une alerte qui ne le concernait même pas.
 *
 * ⚠️ TOUT EST RÉSOLU À LA CONSTRUCTION, RIEN DANS LA VUE.
 * L'ancien gabarit lisait auth()->user(). Dans la file d'attente, personne
 * n'est connecté : la vue aurait planté sur « property on null ». Le numéro et
 * la coopérative sont donc lus ICI, pendant la requête du TPE, et le mail les
 * transporte sous forme de simples textes.
 */
class HeureTpeNonSynchroniseeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** Le numéro (identifiant) de l'utilisateur connecté au TPE. */
    public string $numero;

    /** Le nom de sa coopérative. */
    public string $cooperative;

    /** L'heure que le TPE croyait être, au format d/m/Y H:i:s. */
    public string $heureDuTpe;

    /** L'heure du serveur au même moment, au format d/m/Y H:i:s. */
    public string $heureDuServeur;

    public function __construct(User $user, \DateTimeInterface $heureDuTpe, \DateTimeInterface $heureDuServeur)
    {
        $this->numero = (string) ($user->username ?? '');
        $this->cooperative = (string) (optional($user->agribusiness)->name ?? 'coopérative inconnue');
        $this->heureDuTpe = Carbon::instance($heureDuTpe)->format('d/m/Y H:i:s');
        $this->heureDuServeur = Carbon::instance($heureDuServeur)->format('d/m/Y H:i:s');
    }

    public function build()
    {
        return $this->subject('Date et heure du TPE non synchronisées')
            ->view('emails.others.dateTimeNonSync');
    }
}
