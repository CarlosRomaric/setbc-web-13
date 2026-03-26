<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Panelys\Sms\Sms;

/**
 * Artisan command to send SMS messages via the Lorbouor SMS API.
 *
 * Usage:
 *   // Send to a single phone number
 *   php artisan sms:send "2250700000000" "Votre message ici"
 *
 *   // Send to multiple phone numbers (comma-separated)
 *   php artisan sms:send "2250700000001,2250700000002,2250700000003" "Message pour tous"
 *
 *   // Example with a purchase notification
 *   php artisan sms:send "2250101000000" "Votre achat de 50kg de cacao a ete enregistre. Merci."
 *
 *   // Example notifying multiple cooperatives
 *   php artisan sms:send "2250505000001,2250505000002" "Rappel: veuillez soumettre vos rapports avant le 30 mars."
 */
class SendSms extends Command
{
    protected $signature = 'sms:send {phones : Comma-separated phone numbers} {message : The message content}';

    protected $description = 'Send an SMS to one or multiple phone numbers (comma-separated)';

    public function handle()
    {
        // Parse the comma-separated phone numbers and trim whitespace
        $phones = array_map('trim', explode(',', $this->argument('phones')));
        $message = $this->argument('message');

        // Initialize the SMS service client
        $sms = new Sms();
        $failed = 0;

        // Loop through each phone number and send the message
        foreach ($phones as $phone) {
            $this->info("Sending SMS to {$phone}...");

            try {
                // Call the SMS API, passing the phone as an array (API requirement)
                $response = $sms->send([$phone], $message);

                if ($response->successful()) {
                    $this->info("SMS sent successfully to {$phone}.");
                } else {
                    // Log the failure with the HTTP status code and response body
                    $this->error("Failed to send SMS to {$phone}. Status: {$response->status()}");
                    $this->line($response->body());
                    $failed++;
                }
            } catch (\Exception $e) {
                // Catch network errors or unexpected exceptions
                $this->error("Error sending to {$phone}: {$e->getMessage()}");
                $failed++;
            }
        }

        // Display a summary of sent vs failed messages
        $total = count($phones);
        $sent = $total - $failed;
        $this->newLine();
        $this->info("Done: {$sent}/{$total} SMS sent successfully.");

        // Return non-zero exit code if any message failed
        return $failed > 0 ? 1 : 0;
    }
}
