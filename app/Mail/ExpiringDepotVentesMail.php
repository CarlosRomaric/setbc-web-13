<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ExpiringDepotVentesMail extends Mailable
{
    use Queueable, SerializesModels;

    public $user;
    public $agribusiness;
    public $due_date;
    public $status;
    public $producteur;
    public $montant;
    public $reference;
    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($user, $agribusiness, $due_date, $status, $producteur, $montant)
    {
        $this->user = $user;
        $this->agribusiness = $agribusiness;
        $this->due_date = $due_date;
        $this->status = $status;
        $this->producteur = $producteur;
        $this->montant = $montant;
        
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $subject = $this->status == 'En retard de 1 semaine'
            ? 'SETBC | URGENT: Dépôt vente en retard de paiement'
            : 'SETBC | Alerte: Expiration de dépôt vente';

        return $this->subject($subject)
                    ->view('emails.others.expiringDepotVentes')
                    ->with([
                        'user' => $this->user,
                        'agribusiness' => $this->agribusiness,
                        'dueDate' => $this->due_date,
                        'status' => $this->status,
                        'producteur'=>$this->producteur,
                        'montant'=>$this->montant,
                        'reference'=>$this->reference
                    ]);
    }
}
