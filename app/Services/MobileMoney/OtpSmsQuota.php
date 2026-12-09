<?php

namespace App\Services\MobileMoney;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * ============================================================================
 *  COMBIEN DE SMS OTP PEUVENT PARTIR, ET À QUEL RYTHME
 * ============================================================================
 *
 * Les délais lus en base (OtpService) ne suffisent pas : entre la lecture et
 * l'écriture, il y a l'envoi du SMS. Des requêtes simultanées passent donc toutes.
 * Ici, on RÉSERVE avant d'envoyer, par des opérations atomiques du cache :
 *
 *   reserveSlot() -> un seul envoi à la fois vers un numéro Mobile Money ;
 *   consume()     -> plafonds cumulés, par destinataire et par délégué.
 *
 * ⚠️ CACHE_DRIVER=redis est nécessaire en QA et en production. Le driver « file »
 * incrémente sans verrou : des requêtes simultanées dépassent les plafonds, même
 * sur un seul serveur. Et chaque serveur y compterait de son côté.
 */
class OtpSmsQuota
{
    private const HOUR = 3600;

    private const DAY = 86400;

    /**
     * Après un échec d'envoi, le créneau reste pris ce temps-là : un délai dépassé
     * ne prouve pas que le SMS n'est pas parti.
     */
    private const RETRY_AFTER_FAILURE = 10;

    /** @throws OtpThrottledException si un envoi vers ce numéro est en cours ou récent */
    public function reserveSlot(string $phone): void
    {
        $delay = (int) config('otp.resend_delay_seconds');

        if ($delay <= 0) {
            return;
        }

        // La valeur est l'heure de libération : elle donne le décompte au mobile.
        if (! Cache::add($this->slotKey($phone), Carbon::now()->addSeconds($delay)->getTimestamp(), $delay)) {
            $freeAt = (int) Cache::get($this->slotKey($phone));

            throw new OtpThrottledException(max(1, $freeAt - Carbon::now()->getTimestamp()));
        }
    }

    /** Le SMS a échoué : on raccourcit l'attente, sans la supprimer. */
    public function shortenSlot(string $phone): void
    {
        $delay = min(self::RETRY_AFTER_FAILURE, (int) config('otp.resend_delay_seconds'));

        if ($delay > 0) {
            Cache::put($this->slotKey($phone), Carbon::now()->addSeconds($delay)->getTimestamp(), $delay);
        }
    }

    /** Aucun SMS n'a été tenté : le créneau est rendu tout de suite. */
    public function releaseSlot(string $phone): void
    {
        Cache::forget($this->slotKey($phone));
    }

    /**
     * Compte un SMS, pour le délégué puis pour le destinataire.
     *
     * On incrémente D'ABORD et on compare ensuite : lire puis incrémenter
     * rouvrirait la course que cette classe existe pour fermer.
     *
     * Une demande refusée n'envoie rien : elle ne compte pour personne. Sinon, un
     * délégué qui réessaie en boucle repousserait le compteur au-delà du plafond,
     * et relever ce plafond ne débloquerait plus le numéro.
     *
     * @throws OtpThrottledException si un plafond est atteint
     */
    public function consume(string $recipient, User $delegate): void
    {
        $delegateKey = $this->delegateKey($delegate);

        $this->hit(
            $delegateKey,
            (int) config('otp.max_sms_per_delegate_per_hour'),
            self::HOUR,
            "Vous avez envoyé trop de codes. Réessayez plus tard."
        );

        try {
            $this->hit(
                $this->recipientKey($recipient),
                (int) config('otp.max_sms_per_number_per_day'),
                self::DAY,
                "Ce numéro a reçu trop de codes en 24 heures. Réessayez plus tard."
            );
        } catch (OtpThrottledException $e) {
            // Le numéro refuse : le délégué n'a rien envoyé non plus.
            $this->decrement($delegateKey);

            throw $e;
        }
    }

    /**
     * Le SMS a échoué : il ne compte pas pour le destinataire. Sinon, une panne de
     * la passerelle priverait un producteur de code pendant 24 heures. Il compte
     * toujours pour le délégué, ce qui borne les tentatives pendant une panne.
     */
    public function refundRecipient(string $recipient): void
    {
        $this->decrement($this->recipientKey($recipient));
    }

    /**
     * Compte, puis annule aussitôt si le plafond est dépassé : l'incrément reste
     * atomique, et le compteur ne dépasse jamais durablement le plafond.
     */
    private function hit(string $key, int $max, int $seconds, string $message): void
    {
        if (RateLimiter::hit($key, $seconds) > $max) {
            $this->decrement($key);

            throw new OtpThrottledException(max(1, RateLimiter::availableIn($key)), $message);
        }
    }

    /** Même cache que RateLimiter ; DECR garde la durée de vie de la clé. */
    private function decrement(string $key): void
    {
        Cache::driver(config('cache.limiter'))->decrement($key);
    }

    private function slotKey(string $phone): string
    {
        return "otp-sms:slot:$phone";
    }

    private function recipientKey(string $phone): string
    {
        return "otp-sms:number:$phone";
    }

    /** strtolower : SQL Server peut rendre le même UUID en majuscules. */
    private function delegateKey(User $delegate): string
    {
        return 'otp-sms:delegate:' . strtolower((string) $delegate->getKey());
    }
}
