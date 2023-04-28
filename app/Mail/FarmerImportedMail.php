<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class FarmerImportedMail extends Mailable
{
    use Queueable, SerializesModels;

    public $totalInserted;
    public $excuted;
    public $errors;

    /**
     * Create a new notification instance.
     *
     * @param $excuted
     * @param $totalInserted
     * @param $errors
     */
    public function __construct($excuted, $totalInserted, $errors)
    {
        $this->excuted = $excuted;
        $this->totalInserted = $totalInserted;
        $this->errors = $errors;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function via($notifiable)
    {
        return ['mail'];
    }

	/**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        return $this->subject('Rapport d\'importation des producteurs')
            ->from(config('mail.from.address'), config('mail.from.name'))
            ->view('emails.others.farmer-import', [
                'excuted' => $this->excuted,
                'totalInserted' => $this->totalInserted,
                'errors' => $this->errors
            ]);
    }

}
