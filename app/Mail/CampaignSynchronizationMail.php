<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class CampaignSynchronizationMail extends Mailable
{
    use Queueable, SerializesModels;

    public $agribusiness;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($agribusiness = null)
    {
        $this->agribusiness = $agribusiness;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        return $this->subject('SETBC | Instructions de synchronisation - Campagne cacao 2025-2026')
                    ->view('emails.others.campaignSynchronization')
                    ->with([
                        'agribusiness' => $this->agribusiness,
                    ]);
    }
}