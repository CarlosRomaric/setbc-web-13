<?php

namespace App\Mail;

use App\Models\SealedRemoval;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Confirmation d'un retrait de scellés fait depuis le portail développeur :
 * qui, pourquoi, sur quel chargement, et l'avant / après.
 */
class RetraitScellesMail extends Mailable
{
    use Queueable, SerializesModels;

    public $retrait;
    public $analyse;
    public $auteur;

    public function __construct(SealedRemoval $retrait, array $analyse, User $auteur)
    {
        $this->retrait = $retrait;
        $this->analyse = $analyse;
        $this->auteur = $auteur;
    }

    public function build()
    {
        $references = implode(', ', array_column($this->analyse['chargements'], 'reference'));
        $objet = $this->retrait->mode === SealedRemoval::MODE_ACHAT
            ? 'SNT | Scellés supprimés de leur achat'
            : 'SNT | Scellés retirés du chargement';

        return $this->subject(trim($objet . ($references ? ' ' . $references : '')))
            ->view('emails.others.retrait-scelles', [
                'retrait' => $this->retrait,
                'analyse' => $this->analyse,
                'auteur' => $this->auteur,
            ]);
    }
}
