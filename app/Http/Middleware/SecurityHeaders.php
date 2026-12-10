<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pose les en-têtes de sécurité HTTP sur toutes les réponses (pentest V14) :
 * HSTS (en HTTPS), X-Frame-Options, X-Content-Type-Options, Referrer-Policy,
 * Permissions-Policy et CSP. Réglages dans config/security_headers.php.
 *
 * Un en-tête déjà posé par la réponse (un téléchargement, Nova...) n'est
 * jamais écrasé.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (! config('security_headers.enabled', true) || ! $response instanceof Response) {
            return $response;
        }

        $headers = $response->headers;
        $set = function (string $name, ?string $value) use ($headers) {
            if ($value !== null && $value !== '' && ! $headers->has($name)) {
                $headers->set($name, $value);
            }
        };

        $set('X-Content-Type-Options', 'nosniff');
        $set('X-Frame-Options', config('security_headers.frame_options'));
        $set('Referrer-Policy', config('security_headers.referrer_policy'));
        $set('Permissions-Policy', config('security_headers.permissions_policy'));

        if ($request->isSecure() && config('security_headers.hsts.enabled')) {
            $set('Strict-Transport-Security', 'max-age=' . (int) config('security_headers.hsts.max_age')
                . (config('security_headers.hsts.include_subdomains') ? '; includeSubDomains' : ''));
        }

        $policy = (string) config('security_headers.csp.policy');
        $reportUri = config('security_headers.csp.report_uri');
        if ($policy !== '' && $reportUri) {
            $policy .= '; report-uri ' . $reportUri;
        }

        if (config('security_headers.csp.enforce')) {
            $set('Content-Security-Policy', $policy);
        } else {
            $set('Content-Security-Policy', config('security_headers.csp.enforced'));
            $set('Content-Security-Policy-Report-Only', $policy);
        }

        // Ne pas annoncer la version de PHP.
        $headers->remove('X-Powered-By');
        if (function_exists('header_remove') && ! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
