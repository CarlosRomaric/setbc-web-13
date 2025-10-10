<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class DelegationUserCredentialsMail extends Mailable
{
    use Queueable, SerializesModels;

    public $nom;
    public $prenom;
    public $delegation;
    public $username;
    public $password;
    public $isDuplicate;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($nom, $prenom, $delegation, $username, $password = null, $isDuplicate = false)
    {
        $this->nom = $nom;
        $this->prenom = $prenom;
        $this->delegation = $delegation;
        $this->username = $username;
        $this->password = $password;
        $this->isDuplicate = $isDuplicate;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $subject = $this->isDuplicate
            ? 'SETBC | Rappel - Accès à votre compte délégation'
            : 'SETBC | Vos identifiants de connexion - Compte délégation';

        return $this->subject($subject)
                    ->view('emails.delegation.credentials')
                    ->with([
                        'nom' => $this->nom,
                        'prenom' => $this->prenom,
                        'delegation' => $this->delegation,
                        'username' => $this->username,
                        'password' => $this->password,
                        'isDuplicate' => $this->isDuplicate,
                        'loginUrl' => 'https://setbc.ci',
                    ]);
    }
}
