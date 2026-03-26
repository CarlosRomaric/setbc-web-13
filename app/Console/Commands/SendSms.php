<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Panelys\Sms\Sms;

class SendSms extends Command
{
    protected $signature = 'sms:send {phones : Comma-separated phone numbers} {message : The message content}';

    protected $description = 'Send an SMS to one or multiple phone numbers (comma-separated)';

    public function handle()
    {
        $phones = array_map('trim', explode(',', $this->argument('phones')));
        $message = $this->argument('message');
        $sms = new Sms();
        $failed = 0;

        foreach ($phones as $phone) {
            $this->info("Sending SMS to {$phone}...");

            try {
                $response = $sms->send($phone, $message);

                if ($response->successful()) {
                    $this->info("SMS sent successfully to {$phone}.");
                } else {
                    $this->error("Failed to send SMS to {$phone}. Status: {$response->status()}");
                    $this->line($response->body());
                    $failed++;
                }
            } catch (\Exception $e) {
                $this->error("Error sending to {$phone}: {$e->getMessage()}");
                $failed++;
            }
        }

        $total = count($phones);
        $sent = $total - $failed;
        $this->newLine();
        $this->info("Done: {$sent}/{$total} SMS sent successfully.");

        return $failed > 0 ? 1 : 0;
    }
}
