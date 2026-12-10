<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Notifications\TwoFactorChangedNotification;
use App\Services\Auth\Totp;
use App\Services\Auth\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Inscription et saisie du second facteur des comptes Nova (pentest V3 / V8).
 *
 * Routes /securite/deux-facteurs/* (routes/web.php), sous « auth » et
 * « can:viewNova » : seuls les comptes qui entrent dans Nova s'y inscrivent.
 * Hors du préfixe /admin, que le routeur de Nova capture en entier.
 */
class TwoFactorController extends Controller
{
    private const PENDING_SECRET = 'two_factor.pending_secret';

    private const NEW_RECOVERY_CODES = 'two_factor.new_recovery_codes';

    private TwoFactor $twoFactor;

    public function __construct(TwoFactor $twoFactor)
    {
        $this->twoFactor = $twoFactor;
    }

    /* ---------------- Inscription ---------------- */

    public function showSetup(Request $request)
    {
        $user = $request->user();
        if ($this->twoFactor->isEnabled($user)) {
            return redirect()->route('backend.two-factor.challenge');
        }

        // Le secret reste en session jusqu'à la confirmation : un QR code
        // affiché mais jamais confirmé n'active rien sur le compte.
        $secret = $request->session()->get(self::PENDING_SECRET);
        if (! is_string($secret) || $secret === '') {
            $secret = Totp::generateSecret();
            $request->session()->put(self::PENDING_SECRET, $secret);
        }

        $uri = Totp::provisioningUri($secret, (string) ($user->email ?: $user->username), (string) config('two_factor.issuer'));

        return view('auth.two-factor.setup', [
            'qrCode' => QrCode::size(220)->margin(1)->generate($uri),
            'secretLisible' => trim(chunk_split($secret, 4, ' ')),
        ]);
    }

    public function confirmSetup(Request $request): RedirectResponse
    {
        $request->validate(['code' => 'required|string|max:12']);
        $user = $request->user();

        if ($this->twoFactor->isEnabled($user)) {
            return redirect()->route('backend.two-factor.challenge');
        }

        // Compté AVANT la vérification, puis comparé : des requêtes parallèles
        // ne passent pas entre la lecture du compteur et son incrément.
        if ($response = $this->throttle($request)) {
            return $response;
        }

        $secret = (string) $request->session()->get(self::PENDING_SECRET, '');
        $codes = $secret !== '' ? $this->twoFactor->confirm($user, $secret, (string) $request->input('code')) : null;

        if ($codes === null) {
            Log::warning('Second facteur : code d\'inscription refusé.', ['user_id' => $user->id, 'ip' => $request->ip()]);

            return back()->withErrors(['code' => 'Code incorrect. Vérifiez l\'heure de votre téléphone et réessayez.']);
        }

        $this->clear($request);
        $request->session()->forget(self::PENDING_SECRET);
        $this->twoFactor->markPassed($request->session(), $user);
        $request->session()->put(self::NEW_RECOVERY_CODES, $codes);

        Log::info('Second facteur activé.', ['user_id' => $user->id, 'ip' => $request->ip()]);
        $this->notify($user, 'enabled', $request->ip());

        return redirect()->route('backend.two-factor.recovery-codes');
    }

    /** Codes de secours : montrés UNE fois, juste après l'activation. */
    public function showRecoveryCodes(Request $request)
    {
        $codes = $request->session()->pull(self::NEW_RECOVERY_CODES);
        if (! is_array($codes) || $codes === []) {
            return redirect()->intended(config('nova.path', '/admin'));
        }

        return view('auth.two-factor.recovery-codes', ['codes' => $codes]);
    }

    /* ---------------- Saisie du code ---------------- */

    public function showChallenge(Request $request)
    {
        $user = $request->user();
        if (! $this->twoFactor->isEnabled($user)) {
            return redirect()->route('backend.two-factor.setup');
        }
        if ($this->twoFactor->hasPassed($request->session(), $user)) {
            return redirect()->intended(config('nova.path', '/admin'));
        }

        return view('auth.two-factor.challenge', ['trustDays' => $this->twoFactor->trustDays()]);
    }

    public function verifyChallenge(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => 'nullable|string|max:12',
            'recovery_code' => 'nullable|string|max:20',
        ]);
        $user = $request->user();

        if (! $this->twoFactor->isEnabled($user)) {
            return redirect()->route('backend.two-factor.setup');
        }

        // Compté AVANT la vérification, puis comparé : des requêtes parallèles
        // ne passent pas entre la lecture du compteur et son incrément.
        if ($response = $this->throttle($request)) {
            return $response;
        }

        $recovery = trim((string) $request->input('recovery_code', ''));
        $ok = $recovery !== ''
            ? $this->twoFactor->useRecoveryCode($user, $recovery)
            : $this->twoFactor->verifyCode($user, (string) $request->input('code', ''));

        if (! $ok) {
            Log::warning('Second facteur : code refusé.', [
                'user_id' => $user->id, 'ip' => $request->ip(), 'code_de_secours' => $recovery !== '',
            ]);

            return back()->withErrors(['code' => 'Code incorrect.']);
        }

        $this->clear($request);
        $this->twoFactor->markPassed($request->session(), $user);
        Log::info('Second facteur validé.', [
            'user_id' => $user->id, 'ip' => $request->ip(), 'code_de_secours' => $recovery !== '',
        ]);

        $response = redirect()->intended(config('nova.path', '/admin'));

        if ($recovery !== '') {
            $response->with('two_factor_warning', 'Code de secours utilisé. Il vous en reste '
                . $this->twoFactor->remainingRecoveryCodes($user) . '.');
        }

        if ($request->boolean('trust') && $this->twoFactor->trustDays() > 0) {
            $response->withCookie($this->twoFactor->makeTrustCookie($user));
        }

        return $response;
    }

    /* ---------------- Interne ---------------- */

    private function throttleKey(Request $request): string
    {
        return 'two-factor:' . $request->user()->getKey();
    }

    /**
     * Deux plafonds : par minute (5) contre la rafale, par heure (20) contre
     * l'essai lent — sans lui, ~7 200 codes par jour restaient possibles.
     * L'essai est compté d'abord (RateLimiter::hit est atomique), puis refusé si
     * le compteur dépasse le plafond (contre-revue appsec).
     */
    private function throttle(Request $request): ?RedirectResponse
    {
        $user = $request->user();
        $limits = [
            [$this->throttleKey($request), 60, (int) config('two_factor.attempts_per_minute', 5)],
            [$this->throttleKey($request) . ':heure', 3600, (int) config('two_factor.attempts_per_hour', 20)],
        ];

        $refus = null;
        foreach ($limits as [$key, $decay, $max]) {
            $count = RateLimiter::hit($key, $decay);

            // Plafond horaire tout juste atteint : le titulaire est prévenu (une fois).
            if ($decay === 3600 && $count === $max) {
                Log::alert('Second facteur : plafond horaire d\'essais atteint, compte bloqué une heure.', [
                    'user_id' => $user->id, 'ip' => $request->ip(),
                ]);
                $this->notify($user, 'locked', $request->ip());
            }

            if ($count > $max && $refus === null) {
                Log::warning('Second facteur : trop d\'essais.', ['user_id' => $user->id, 'ip' => $request->ip()]);
                $refus = back()->withErrors([
                    'code' => 'Trop d\'essais. Réessayez dans ' . (int) ceil(RateLimiter::availableIn($key) / 60) . ' minute(s).',
                ]);
            }
        }

        return $refus;
    }

    private function clear(Request $request): void
    {
        RateLimiter::clear($this->throttleKey($request));
        RateLimiter::clear($this->throttleKey($request) . ':heure');
    }

    private function notify($user, string $event, ?string $ip): void
    {
        if (empty($user->email)) {
            return;
        }

        try {
            $user->notify(new TwoFactorChangedNotification($event, $ip));
        } catch (\Throwable $e) {
            // L'envoi ne doit pas bloquer l'activation ; l'événement est déjà journalisé.
            Log::error('Second facteur : mail de notification non envoyé.', ['user_id' => $user->id, 'erreur' => $e->getMessage()]);
        }
    }
}
