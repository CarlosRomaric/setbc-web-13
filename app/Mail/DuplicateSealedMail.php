<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Contracts\Queue\ShouldQueue;

class DuplicateSealedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @var array
     */
    public $duplicateSealed;

    /**
     * @var string
     */
    public $purchaseDate;

    /**
     * @var string
     */
    public $delegateName;

    /**
     * Create a new message instance.
     *
     * @param array $duplicateSealed
     * @param string $purchaseDate
     * @param string $delegateName
     */
    public function __construct($duplicateSealed, $purchaseDate, $delegateName)
    {
        $this->duplicateSealed = $duplicateSealed;
        $this->purchaseDate = $purchaseDate;
        $this->delegateName = $delegateName;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        return $this->subject('Détection de doublons de scellés')
            ->from(config('mail.from.address'), config('mail.from.name'))
            ->view('emails.others.duplicate-sealed', [
                'duplicateSealed' => $this->duplicateSealed,
                'purchaseDate' => $this->purchaseDate,
                'delegateName' => $this->delegateName
            ]);
    }
}
