<?php


namespace App\Panelys\Sms\Utilities\Sms;


use Illuminate\Support\Facades\Http;

class Sms
{
    public function balance()
    {
        return Http::acceptJson()
            ->withHeaders([
                'Authorization' => 'Bearer ' . config('app.sms_api_token')
            ])->get(config('app.sms_api_url') . "/balance");
    }

    public function send($contacts, $content)
    {
        return Http::acceptJson()
            ->withHeaders([
                'Authorization' => 'Bearer ' . config('app.sms_api_token')
            ])->post(config('app.sms_api_url') . "/send-message", [
                'content' => $content,
                'phone_number' => $contacts,
            ]);
    }

    public function sendInJob($contacts, $content)
    {
        return Http::acceptJson()
            ->withHeaders([
                'Authorization' => 'Bearer ' . config('app.sms_api_token')
            ])->post(config('app.sms_api_url') . "/send-message/in-background", [
                'content' => $content,
                'phone_number' => $contacts,
            ]);
    }
}
