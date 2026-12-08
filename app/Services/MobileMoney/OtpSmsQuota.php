<?php

namespace App\Services\MobileMoney;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Combien de SMS OTP peuvent partir : par destinataire (24 h) et par délégué (1 h).
 *
 * ⚠️ CACHE_DRIVER=redis est nécessaire en QA et en production. Le driver « file »
 * incrémente sans verrou : des requêtes simultanées dépassent les plafonds, et
 * chaque serveur compterait de son côté.
 */
class OtpSmsQuota
{
    private const HOUR = 3600;

    private const DAY = 86400;

    /**
     * Compte un SMS, pour le délégué puis pour le destinataire.
     *
     * On incrémente D'ABORD et on compare ensuite : lire puis incrémenter laisserait
     * passer des requêtes simultanées.
     *
     * @throws OtpThrottledException si un plafond est atteint
     */
    public function consume(string $recipient, User $delegate): void
    {
        $this->hit(
            // strtolower : SQL Server peut rendre le même UUID en majuscules.
            'otp-sms:delegate:' . strtolower((string) $delegate->getKey()),
            (int) config('otp.max_sms_per_delegate_per_hour'),
            self::HOUR,
            'Vous avez envoyé trop de codes. Réessayez plus tard.'
        );

        $this->hit(
            $this->recipientKey($recipient),
            (int) config('otp.max_sms_per_number_per_day'),
            self::DAY,
            'Ce numéro a reçu trop de codes en 24 heures. Réessayez plus tard.'
        );
    }

    /**
     * Le SMS a échoué : il ne compte pas pour le destinataire. Sinon, une panne de
     * la passerelle priverait un producteur de code pendant 24 heures. Il compte
     * toujours pour le délégué, ce qui borne les tentatives pendant une panne.
     */
    public function refundRecipient(string $recipient): void
    {
        Cache::driver(config('cache.limiter'))->decrement($this->recipientKey($recipient));
    }

    private function hit(string $key, int $max, int $seconds, string $message): void
    {
        if (RateLimiter::hit($key, $seconds) > $max) {
            throw new OtpThrottledException(max(1, RateLimiter::availableIn($key)), $message);
        }
    }

    private function recipientKey(string $phone): string
    {
        return "otp-sms:number:$phone";
    }
}
