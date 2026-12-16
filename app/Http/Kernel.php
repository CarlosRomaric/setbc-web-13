<?php

namespace App\Http;

use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Console\Scheduling\Schedule;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array
     */
    protected $middleware = [
        \App\Http\Middleware\TrustHosts::class, // pentest V4 — voir la classe
        \App\Http\Middleware\TrustProxies::class,
        \App\Http\Middleware\SecurityHeaders::class, // pentest V14 — voir config/security_headers.php
        \App\Http\Middleware\RestrictAdminByIp::class, // pentest V8, V11 — après TrustProxies et SecurityHeaders, voir config/admin_access.php
        \Illuminate\Http\Middleware\HandleCors::class, // Laravel 9 : remplace fruitcake/laravel-cors, même config/cors.php
        \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array
     */
    protected $middlewareGroups = [
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \App\Http\Middleware\AuthenticateSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\MonitoringMiddleware::class,
        ],

        'api' => [
            // \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
            'throttle:api',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\MonitoringMiddleware::class,
        ],
    ];

    /**
     * The application's route middleware.
     *
     * These middleware may be assigned to groups or used individually.
     *
     * @var array
     */
    protected $routeMiddleware = [
        'auth' => \App\Http\Middleware\Authenticate::class,
        'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
        'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
        'can' => \Illuminate\Auth\Middleware\Authorize::class,
        'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
        'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
        'signed' => \Illuminate\Routing\Middleware\ValidateSignature::class,
        'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        // Échecs de connexion par adresse IP (pentest V3) — voir la classe.
        'login.ip' => \App\Http\Middleware\ThrottleFailedLoginsByIp::class,
        'support.agent' => \App\Http\Middleware\EnsureSupportAgent::class,
        // Second facteur (pentest V3 / V8) : Nova, Horizon, Telescope, /askai.
        'two-factor' => \App\Http\Middleware\EnsureNovaTwoFactor::class,
        'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
        'custom_rate_limiter' => \App\Http\Middleware\PreventSameRequest::class,
        'custom_rate_limiter_sync' => \App\Http\Middleware\PreventSameRequestSync::class,
        'custom_rate_limiter_dv'=> \App\Http\Middleware\PreventSameRequestDepotVente::class,
        // Refuse les dépôts-ventes quand les paiements Push sont coupés (portail
        // développeur). À placer AVANT custom_rate_limiter_dv sur la route.
        'push.payments.dv' => \App\Http\Middleware\BlockDepotVenteWhenPushPaymentsDisabled::class,
        // Vérifie la signature HMAC des webhooks Push. Journalise sans rejeter tant que
        // producer-payout.webhook_verify est faux.
        'push.webhook.signature' => \App\Http\Middleware\VerifyPushWebhookSignature::class,
        // Serveur MCP (routes/mcp.php) — voir config/mcp.php.
        'mcp.enabled' => \App\Http\Middleware\Mcp\EnsureMcpEnabled::class,
        'mcp.auth' => \App\Http\Middleware\Mcp\McpAuthenticate::class,
        'mcp.log' => \App\Http\Middleware\Mcp\McpLogRequests::class,
        'mcp.oauth' => \App\Http\Middleware\Mcp\GuardMcpOAuth::class,
        // Cartes du tableau de bord servies depuis le cache (dashboard:warm-kpis).
        'dashboard.kpi.cache' => \App\Http\Middleware\ServeDashboardKpiFromCache::class,

    ];

    /**
     * Ordre imposé aux middlewares d'une route, quel que soit l'ordre déclaré.
     *
     * ⚠️ La liste de Laravel ne nomme que Illuminate\…\EncryptCookies, pas notre
     * sous-classe : rien n'empêchait alors StartSession de passer DEVANT le
     * déchiffrement des cookies. C'est arrivé sur /oauth/* quand throttle:oauth a
     * été mis devant le groupe web (lot 4 du pentest, d54253ce) : cookie de
     * session lu et écrit en clair, utilisateur vu comme déconnecté, url.intended
     * perdu, et la connexion de Claude (MCP) finissait au tableau de bord au lieu
     * de l'écran de consentement (constaté le 14/12/2026).
     */
    protected $middlewarePriority = [
        \App\Http\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
        \Illuminate\Routing\Middleware\ThrottleRequests::class,
        \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
        \Illuminate\Session\Middleware\AuthenticateSession::class,
        \Illuminate\Routing\Middleware\SubstituteBindings::class,
        \Illuminate\Auth\Middleware\Authorize::class,
    ];

    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('telescope:prune --hours=48')->daily();
    }
}