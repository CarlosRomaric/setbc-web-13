<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class FarmerImportedMail extends Mailable
{
    use Queueable, SerializesModels;


    public $description;
    public $start;
    public $end;

    /**
     * Create a new notification instance.
     *
     * @param $description
     * @param $start
     * @param $end
     */
    public function __construct($description, $start, $end)
    {
        $this->description = $description;
        $this->start = $start;
        $this->end = $end;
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
                'description' => $this->description,
                'start' => $this->start,
                'end' => $this->end
            ]);
    }

}
