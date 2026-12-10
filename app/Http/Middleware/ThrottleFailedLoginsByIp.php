<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * ============================================================================
 *  LIMITE DES ÉCHECS DE CONNEXION PAR ADRESSE IP (pentest Panelys, V3)
 * ============================================================================
 *
 * Les contrôleurs de connexion comptent déjà les échecs PAR IDENTIFIANT
 * (ThrottlesLogins). Le rapport a montré qu'il suffisait de changer d'identifiant
 * pour repartir de zéro : 54 essais sur 3 comptes depuis une seule IP, aucun
 * blocage. Ce middleware ajoute un plafond d'échecs par adresse IP, tous
 * identifiants confondus.
 *
 * Seuls les ÉCHECS comptent : un bureau entier derrière la même connexion peut se
 * connecter normalement. Une réussite n'efface PAS ce compteur (sinon un
 * attaquant le remettrait à zéro avec son propre compte).
 *
 * Usage : login.ip:<échecs max>,<fenêtre en minutes>,<mode>,<point d'entrée>
 *   mode « flag »    : échec = le contrôleur a posé l'attribut de requête
 *                      « login_failed » (web et API mobile : seuls les MAUVAIS
 *                      IDENTIFIANTS comptent, pas un refus pour version d'appli
 *                      périmée ou compte désactivé) ;
 *   mode « session » : échec = toujours déconnecté après la requête (Nova, dont
 *                      le contrôleur est dans vendor/).
 *
 * ⚠️ Mobile : les opérateurs placent beaucoup de terminaux derrière la même IP
 * (CGNAT). Le plafond y est volontairement large.
 */
class ThrottleFailedLoginsByIp
{
    private RateLimiter $limiter;

    public function __construct(RateLimiter $limiter)
    {
        $this->limiter = $limiter;
    }

    public function handle(Request $request, Closure $next, $maxFailures = 30, $decayMinutes = 15, $mode = 'flag', $endpoint = null)
    {
        if (! $request->isMethod('POST')) {
            return $next($request);
        }

        // Un compteur par point d'entrée : web, Nova et mobile ont des plafonds
        // différents, ils ne doivent pas s'additionner.
        //
        // ⚠️ Le nom vient de la déclaration de la route, JAMAIS de l'URL reçue :
        // le routeur décode l'URL (« /logi%6E » arrive sur /login) mais
        // path() ne le fait pas, et chaque écriture ouvrait un compteur neuf
        // (revue appsec du lot 2).
        $endpoint = $endpoint ?: (optional($request->route())->getName() ?: 'login');
        $key = 'login-ip-failures:' . $endpoint . '|' . $request->ip();

        if ($this->limiter->tooManyAttempts($key, (int) $maxFailures)) {
            return $this->lockedOut($request, $this->limiter->availableIn($key), $mode);
        }

        $response = $next($request);

        if ($this->failed($request, $response, $mode)) {
            $this->limiter->hit($key, (int) $decayMinutes * 60);
        }

        return $response;
    }

    private function failed(Request $request, Response $response, string $mode): bool
    {
        if ($mode === 'flag') {
            return $request->attributes->get('login_failed') === true;
        }

        // Nova : réussite = session ouverte.
        return ! Auth::guard()->check();
    }

    private function lockedOut(Request $request, int $seconds, string $mode)
    {
        $message = 'Trop de tentatives de connexion depuis votre réseau. Veuillez réessayer dans '
            . max(1, (int) ceil($seconds / 60)) . ' minute(s).';

        if ($request->expectsJson() || $request->is('api/*')) {
            return new JsonResponse(['success' => false, 'message' => $message], 429, ['Retry-After' => $seconds]);
        }

        // Le formulaire web affiche l'erreur « throttle » ; celui de Nova
        // (vendor) n'affiche que « email » ou « password ».
        throw ValidationException::withMessages([$mode === 'session' ? 'email' : 'throttle' => [$message]]);
    }
}
