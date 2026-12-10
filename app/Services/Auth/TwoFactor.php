<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/**
 * Second facteur TOTP des comptes Nova (pentest V3 / V8).
 *
 * ⚠️ TROIS PIÈGES TENUS ICI :
 *
 *  1. Le REJEU. Un code reste valable ~90 s (fenêtre ±1 pas) : sans mémoire du
 *     dernier pas accepté, un code vu par-dessus l'épaule ou intercepté resservirait.
 *     Chaque pas n'est accepté qu'une fois par compte.
 *
 *  2. La SESSION PARTAGÉE. Nova et le back-office web ont la même session : un
 *     utilisateur connecté sur /login arrive dans /admin sans repasser par l'écran
 *     de Nova. La validation du second facteur est donc rangée EN SESSION, liée à
 *     l'id du compte, et contrôlée à chaque requête Nova (EnsureNovaTwoFactor).
 *
 *  3. L'« APPAREIL DE CONFIANCE ». Le cookie porte une empreinte du secret TOTP
 *     ET du mot de passe : un changement de mot de passe ou une réinitialisation
 *     du second facteur l'invalide sans rien avoir à révoquer.
 */
class TwoFactor
{
    public const SESSION_KEY = 'two_factor.passed_user';

    public const TRUST_COOKIE = 'setbc_2fa_appareil';

    public function isEnabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && ! empty($user->two_factor_secret);
    }

    /**
     * Active le second facteur si le code correspond au secret en cours
     * d'inscription. Renvoie les codes de secours en clair (affichés une fois),
     * ou null si le code est faux.
     *
     * @return string[]|null
     */
    public function confirm(User $user, string $secret, string $code): ?array
    {
        $step = Totp::verify($secret, $code, (int) config('two_factor.window', 1));
        if ($step === null || ! $this->consumeStep($user, $step)) {
            return null;
        }

        $codes = $this->newRecoveryCodes();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => array_map([$this, 'hashRecoveryCode'], $codes),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $codes;
    }

    public function verifyCode(User $user, string $code): bool
    {
        if (! $this->isEnabled($user)) {
            return false;
        }

        $step = Totp::verify($user->two_factor_secret, $code, (int) config('two_factor.window', 1));

        return $step !== null && $this->consumeStep($user, $step);
    }

    /** Un code de secours ne sert qu'une fois : il est retiré de la liste. */
    public function useRecoveryCode(User $user, string $code): bool
    {
        if (! $this->isEnabled($user)) {
            return false;
        }

        $hash = $this->hashRecoveryCode($code);
        $remaining = [];
        $found = false;
        foreach ((array) $user->two_factor_recovery_codes as $stored) {
            if (! $found && hash_equals((string) $stored, $hash)) {
                $found = true;
                continue;
            }
            $remaining[] = $stored;
        }

        if ($found) {
            $user->forceFill(['two_factor_recovery_codes' => $remaining])->save();
        }

        return $found;
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return count((array) $user->two_factor_recovery_codes);
    }

    public function reset(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    /* ---------------- Session ---------------- */

    public function markPassed(Session $session, User $user, bool $regenerate = true): void
    {
        // Nouvel identifiant de session au changement de niveau de confiance
        // (fixation de session), en gardant les données.
        if ($regenerate) {
            $session->migrate(true);
        }
        $session->put(self::SESSION_KEY, $this->sessionMarker($user));
    }

    /**
     * Le marqueur porte la date d'activation : une réinitialisation du second
     * facteur (commande 2fa:reinitialiser) invalide aussi les sessions ouvertes.
     */
    public function hasPassed(Session $session, User $user): bool
    {
        return $this->isEnabled($user) && $session->get(self::SESSION_KEY) === $this->sessionMarker($user);
    }

    private function sessionMarker(User $user): string
    {
        return $user->getKey() . '|' . optional($user->two_factor_confirmed_at)->getTimestamp();
    }

    /* ---------------- Appareil de confiance ---------------- */

    public function trustDays(): int
    {
        return max(0, (int) config('two_factor.trust_days', 0));
    }

    public function makeTrustCookie(User $user): SymfonyCookie
    {
        $days = $this->trustDays();
        $payload = json_encode([
            'u' => (string) $user->getKey(),
            'e' => now()->addDays($days)->getTimestamp(),
            'f' => $this->fingerprint($user),
        ]);

        // Chiffré par le middleware EncryptCookies du groupe « web ».
        return Cookie::make(self::TRUST_COOKIE, $payload, $days * 24 * 60, null, null, null, true, false, 'lax');
    }

    public function isTrustedDevice(Request $request, User $user): bool
    {
        if ($this->trustDays() === 0 || ! $this->isEnabled($user)) {
            return false;
        }

        $data = json_decode((string) $request->cookie(self::TRUST_COOKIE), true);
        if (! is_array($data) || ! isset($data['u'], $data['e'], $data['f'])) {
            return false;
        }

        return $data['u'] === (string) $user->getKey()
            && (int) $data['e'] > now()->getTimestamp()
            && hash_equals($this->fingerprint($user), (string) $data['f']);
    }

    /* ---------------- Interne ---------------- */

    /** Refuse un pas déjà accepté pour ce compte (ou plus ancien). */
    private function consumeStep(User $user, int $step): bool
    {
        // Cache::add est atomique : de deux requêtes simultanées portant le
        // même code, une seule réserve le pas (revue appsec).
        if (! Cache::add('two_factor:step:' . $user->getKey() . ':' . $step, true, now()->addMinutes(10))) {
            return false;
        }

        // Un code plus ancien que le dernier accepté est refusé lui aussi.
        $key = 'two_factor:last_step:' . $user->getKey();
        $last = Cache::get($key);
        if ($last !== null && $step < (int) $last) {
            return false;
        }

        Cache::put($key, max($step, (int) $last), now()->addMinutes(10));

        return true;
    }

    /** @return string[] */
    private function newRecoveryCodes(): array
    {
        $codes = [];
        for ($i = 0; $i < (int) config('two_factor.recovery_codes', 8); $i++) {
            $codes[] = Str::upper(Str::random(5) . '-' . Str::random(5));
        }

        return $codes;
    }

    private function hashRecoveryCode(string $code): string
    {
        return hash('sha256', Str::upper(trim($code)));
    }

    private function fingerprint(User $user): string
    {
        return hash_hmac('sha256', $user->getKey() . '|' . $user->two_factor_secret . '|' . $user->password, (string) config('app.key'));
    }
}
