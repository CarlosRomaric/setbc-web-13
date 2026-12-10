<?php

namespace App\Http\Middleware;

use App\Services\Auth\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Exige le second facteur sur toutes les routes Nova (pentest V3 / V8), et —
 * alias « two-factor » — sur Horizon, Telescope, /askai et l'écriture de la base
 * de connaissances (revue appsec).
 *
 * Posé en DERNIER dans config('nova.middleware'), après Authorize : un compte
 * sans NOVA ACCES reçoit le 403 de Nova et n'est pas envoyé vers l'inscription.
 *
 * ⚠️ Contrôlé à CHAQUE requête et non à la connexion : Nova partage la session
 * du back-office web, on peut donc arriver sur /admin sans passer par son écran
 * de connexion.
 */
class EnsureNovaTwoFactor
{
    private TwoFactor $twoFactor;

    public function __construct(TwoFactor $twoFactor)
    {
        $this->twoFactor = $twoFactor;
    }

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! config('two_factor.nova_enabled') || $user === null) {
            return $next($request);
        }

        if ($this->twoFactor->hasPassed($request->session(), $user)) {
            return $next($request);
        }

        if ($this->twoFactor->isTrustedDevice($request, $user)) {
            // Sans changer d'identifiant de session : Nova lance plusieurs appels
            // XHR en parallèle, une régénération ici les déconnecterait.
            $this->twoFactor->markPassed($request->session(), $user, false);
            Log::info('Second facteur : appareil de confiance reconnu.', ['user_id' => $user->id, 'ip' => $request->ip()]);

            return $next($request);
        }

        $target = $this->twoFactor->isEnabled($user)
            ? route('backend.two-factor.challenge')
            : route('backend.two-factor.setup');

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Second facteur requis.', 'redirect' => $target], 403);
        }

        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->to($target);
    }
}
