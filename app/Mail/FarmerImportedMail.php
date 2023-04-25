<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class FarmerImportedMail extends Mailable
{
    use Queueable, SerializesModels;

    public $inserted;

    public $errors;

    /**
     * Create a new notification instance.
     *
     * @param $inserted
     * @param $errors
     */
    public function __construct($inserted, $errors)
    {
        $this->inserted = $inserted;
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
                'inserted' => $this->inserted,
                'errors' => $this->errors
            ]);
    }

}
