<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * Publie /.well-known/security.txt (RFC 9116) à partir de config/security_txt.php.
 */
class SecurityTxtController extends Controller
{
    public function __invoke(): Response
    {
        $contacts = config('security_txt.contacts', []);

        abort_if(empty($contacts), 404);

        $lines = [];
        foreach ($contacts as $contact) {
            $lines[] = 'Contact: ' . $contact;
        }

        // Expires est recalculé à chaque appel : le fichier ne périme jamais
        // tant que le contact reste configuré.
        $lines[] = 'Expires: ' . now()->addDays(max(1, (int) config('security_txt.expires_days', 365)))
            ->startOfDay()->utc()->format('Y-m-d\TH:i:s\Z');

        if ($languages = config('security_txt.preferred_languages')) {
            $lines[] = 'Preferred-Languages: ' . $languages;
        }

        if ($policy = config('security_txt.policy')) {
            $lines[] = 'Policy: ' . $policy;
        }

        $lines[] = 'Canonical: ' . rtrim((string) config('app.url'), '/') . '/.well-known/security.txt';

        return response(implode("\n", $lines) . "\n", 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
    }
}
