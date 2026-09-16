<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class AutoCreatedSealedsReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public $carnets;
    public $inconnus;

    public function __construct(array $carnets, Collection $inconnus)
    {
        $this->carnets = $carnets;
        $this->inconnus = $inconnus;
    }

    public function build()
    {
        return $this->subject('SNT | Scellés créés à l\'usage : lots à créer')
            ->view('emails.others.auto-created-sealeds', [
                'carnets' => $this->carnets,
                'inconnus' => $this->inconnus,
            ]);
    }
}
