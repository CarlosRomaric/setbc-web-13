<?php

namespace App\Mail;

use App\Models\RechargeRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class RechargeRequestMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @var RechargeRequest
     */
    public $rechargeRequest;

    /**
     * Create a new notification instance.
     *
     * @param RechargeRequest $rechargeRequest
     */
    public function __construct(RechargeRequest $rechargeRequest)
    {
        $this->rechargeRequest = $rechargeRequest;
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
        return $this->subject('Demande de rechargement UV')
            ->from(config('mail.from.address'), config('mail.from.name'))
            ->view('emails.others.recharge-request', [
                'rechargeRequest' => $this->rechargeRequest
            ]);
    }

}