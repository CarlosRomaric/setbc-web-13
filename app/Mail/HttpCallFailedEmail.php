<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class HttpCallFailedEmail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public string $exception;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct(string $exception)
    {
        $this->exception = $exception;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        return $this->subject('Http Call Failed')
            ->from(config('mail.from.address'), config('mail.from.name'))
            ->view('emails.others.http-call-failed', [
                'exception', $this->exception
            ]);
    }
}
