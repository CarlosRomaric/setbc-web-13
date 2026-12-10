<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/tableau-bord';

    /**
     * The controller namespace for the application.
     *
     * When present, controller route declarations will automatically be prefixed with this namespace.
     *
     * @var string|null
     */
    // protected $namespace = 'App\\Http\\Controllers';

    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::prefix('api')
                ->middleware('api')
                ->namespace($this->namespace)
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->namespace($this->namespace)
                ->group(base_path('routes/web.php'));

            // Serveur MCP : ni « web » ni « api », voir l'en-tête du fichier.
            Route::group([], base_path('routes/mcp.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by(optional($request->user())->id ?: $request->ip());
        });

        /**
         * Formulaire public « mot de passe oublié » : 3 demandes par 10 minutes.
         *
         * La clé est l'ADRESSE, pas l'IP : ce qu'on protège, c'est la boîte mail
         * visée (et notre quota d'envoi SES). Le compteur s'applique aussi aux
         * adresses inconnues : la limite ne révèle donc pas si un compte existe.
         */
        RateLimiter::for('password-forgot', function (Request $request) {
            $email = $request->input('email');

            return Limit::perMinutes(10, 3)
                ->by('password-forgot:' . (is_string($email) ? mb_strtolower(trim($email)) : $request->ip()))
                ->response(function () {
                    session()->now('status', 'error');
                    session()->now('message', 'Trop de demandes pour cette adresse. Veuillez réessayer dans quelques minutes.');

                    return response()->view('backend.auth.forget', [], 429);
                });
        });

        // Serveur MCP : par utilisateur (posé par McpAuthenticate, qui passe avant).
        /**
         * Formulaires de réinitialisation Nova (pentest V9) : 5 envois par IP en
         * 10 minutes. Par IP et non par adresse email : c'est l'énumération d'une
         * LISTE d'adresses qu'on freine.
         */
        RateLimiter::for('nova-password', function (Request $request) {
            return Limit::perMinutes(10, 5)->by('nova-password:' . $request->ip());
        });

        RateLimiter::for('mcp', function (Request $request) {
            return Limit::perMinute(config('mcp.requests_per_minute'))
                ->by('mcp:' . optional($request->user())->id);
        });

        /**
         * Serveur OAuth Passport (/oauth/*) : 30 appels par minute et par IP.
         * L'application mobile n'y passe pas (jetons personnels émis par
         * /api/v1/auth/login) ; seuls les clients MCP l'utilisent, et un parcours
         * complet (autorisation, consentement, jeton) tient en moins de dix appels.
         */
        RateLimiter::for('oauth', function (Request $request) {
            return Limit::perMinute(30)->by('oauth:' . $request->ip());
        });

        // Enregistrement de clients MCP : ouvert sans compte, donc borné par IP.
        RateLimiter::for('mcp-register', function (Request $request) {
            return Limit::perHour(config('mcp.registrations_per_hour'))->by('mcp-register:' . $request->ip());
        });

        /**
         * ====================================================================
         *  RELANCE DE PAIEMENT : PLAFOND PAR PAIEMENT, PAS PAR APPELANT
         * ====================================================================
         *
         * ⚠️ LA CLÉ EST L'IDENTIFIANT DU PAIEMENT, VOLONTAIREMENT.
         *
         * Plafonner par IP punirait tout un village : les mobiles des délégués
         * sortent derrière le NAT de l'opérateur, et un seul appelant insistant
         * bloquerait les relances légitimes de tous les autres. Ce qu'il faut
         * borner, c'est le nombre de fois qu'UN MÊME paiement peut être relancé.
         *
         * Filet de sécurité, pas la protection de tête : le verrou de
         * PaiementController::retry() ferme la fenêtre du double débit. Celui-ci
         * arrête seulement la boucle — 21 appels en quelques secondes lors de
         * l'incident QA du 03/09/2026. Six par minute laissent large marge à un
         * délégué qui réessaie de bonne foi après un refus.
         */
        RateLimiter::for('payment-retry', function (Request $request) {
            return Limit::perMinute(6)->by('payment-retry:'.($request->get('id') ?: $request->ip()));
        });
    }
}
