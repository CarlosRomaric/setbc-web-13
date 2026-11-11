<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var string[]
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var string[]
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (\Throwable $e) {
            if ($e instanceof \League\OAuth2\Server\Exception\OAuthServerException) {
                logger()->error('OAuth error', [
                    'url' => request()->fullUrl(),
                    'method' => request()->method(),
                    'message' => $e->getMessage(),
                    'hint' => $e->getHint(),
                    'error_type' => $e->getErrorType(),
                    'http_status' => $e->getHttpStatusCode(),
                    'ip' => request()->ip(),
                    'user_agent' => request()->userAgent()
                ]);

                // Return false to stop this exception from being reported by default exception handler
                return false;
            }
        });

        $this->registerFarmerPhonesFrenchErrors();
    }

    /**
     * Erreurs en français pour l'API des numéros producteurs
     * (GET /api/v1/farmers/phones/archive), lue par les TPE.
     *
     * Pourquoi seulement cette API : les messages anglais par défaut de Laravel
     * (« Unauthenticated. », « Too Many Attempts. ») sont renvoyés par TOUTE l'API
     * mobile, et l'application peut déjà s'appuyer sur ces textes ailleurs. On ne
     * les change donc que là où l'équipe mobile l'a demandé.
     *
     * Toutes les erreurs ont la même forme : {"success": false, "message": "..."}.
     * Elles sont aussi TOUJOURS en JSON, même si le TPE oublie l'en-tête
     * « Accept: application/json » : sans ça, Laravel répondait à un jeton absent
     * par une redirection 302 vers une page HTML.
     */
    private function registerFarmerPhonesFrenchErrors(): void
    {
        $concerne = fn ($request) => $request->is('api/v1/farmers/phones', 'api/v1/farmers/phones/*');

        // 401 : jeton absent, invalide ou expiré.
        $this->renderable(function (AuthenticationException $e, $request) use ($concerne) {
            if ($concerne($request)) {
                return response()->json([
                    'success' => false,
                    'message' => "Votre session a expiré ou votre jeton n'est pas valide. Reconnectez-vous.",
                ], 401, [], JSON_UNESCAPED_UNICODE);
            }
        });

        // 429 : plus de 60 appels par minute. On garde les en-têtes Retry-After et
        // X-RateLimit-* posés par Laravel : le TPE s'en sert pour savoir quand réessayer.
        $this->renderable(function (ThrottleRequestsException $e, $request) use ($concerne) {
            if ($concerne($request)) {
                $secondes = (int) ($e->getHeaders()['Retry-After'] ?? 60);

                return response()->json([
                    'success' => false,
                    'message' => "Trop de requêtes. Réessayez dans {$secondes} secondes.",
                ], 429, $e->getHeaders(), JSON_UNESCAPED_UNICODE);
            }
        });

        // 404 d'une adresse inconnue sous /farmers/phones (ex. l'ancienne liste
        // paginée /farmers/phones, supprimée le 2026-11-10).
        $this->renderable(function (NotFoundHttpException $e, $request) use ($concerne) {
            if ($concerne($request)) {
                return response()->json([
                    'success' => false,
                    'message' => "Cette adresse n'existe pas. Utilisez GET /api/v1/farmers/phones/archive.",
                ], 404, [], JSON_UNESCAPED_UNICODE);
            }
        });

        // 500 : erreur inattendue. En local (APP_DEBUG=true) on laisse le détail
        // technique de Laravel pour déboguer ; en QA/PROD, un message clair sans
        // aucun détail interne. L'erreur est de toute façon journalisée (report).
        $this->renderable(function (Throwable $e, $request) use ($concerne) {
            $dejaTraitee = $e instanceof HttpExceptionInterface      // 404, 429… ont leur propre code
                || $e instanceof AuthenticationException;            // 401, traité plus haut

            if ($concerne($request) && !config('app.debug') && !$dejaTraitee) {
                return response()->json([
                    'success' => false,
                    'message' => 'Une erreur est survenue sur le serveur. Réessayez plus tard.',
                ], 500, [], JSON_UNESCAPED_UNICODE);
            }
        });
    }
}
