<?php

namespace App\Providers;

use App\Models\Permission;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;
use App\Models\Model;
use App\Models\Year;
use App\Policies\ResourcePolicy;
use App\Policies\YearPolicy;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array
     */
    protected $policies = [
        // 'App\Models\Model' => 'App\Policies\ModelPolicy',
        Model::class => ResourcePolicy::class,
        Year::class => YearPolicy::class
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        if (! $this->app->routesAreCached()) {
            // mcp.oauth n'agit que sur les clients du serveur MCP (PKCE S256,
            // scope mcp, permission avant consentement) — voir GuardMcpOAuth.
            // throttle:oauth (pentest, point informatif) : plafond par IP sur
            // tout /oauth/*, en plus du « throttle » par défaut de /oauth/token.
            //
            // Seules les routes d'autorisation et de jeton sont publiées. Les
            // routes de gestion de Passport (/oauth/clients,
            // /oauth/personal-access-tokens, /oauth/scopes, /oauth/token/refresh)
            // laissaient n'importe quel compte web créer un client OAuth
            // ordinaire — sans l'approbation imposée aux clients MCP — puis
            // faire approuver son lien de consentement par un autre utilisateur :
            // la chaîne V5 / V6 du pentest, rouverte (vérification du 11/12/2026).
            // L'application mobile n'en dépend pas : ses jetons sont créés en
            // interne par createToken().
            Passport::routes(function ($router) {
                $router->forAuthorization();
                $router->forAccessTokens();
            }, ['middleware' => ['throttle:oauth', 'mcp.oauth']]);
        }

        // Le seul scope nommé de l'application. Les jetons existants (appli
        // mobile) portent « * » et ne sont pas concernés ; un jeton « * »
        // n'ouvre pas /mcp pour autant (McpAuthenticate exige « mcp » écrit).
        Passport::tokensCan([
            'mcp' => 'Interroger les données SETBC depuis Claude, en votre nom',
        ]);

        if (Schema::hasTable('permissions')) {
            Permission::with('roles')->get()->map(function ($permission) {
                Gate::define($permission->name, function ($user) use ($permission) {
                    return $user->hasPermissionTo($permission);
                });
            });
        }

        // Developer gate
        Gate::define('viewDeveloper', function ($user) {
            return $user->roles()->whereIn('name', ['DEVELOPER', 'developer'])->exists();
        });

        Gate::define('manageSealedFormats', function ($user) {
            return $user->isAdmin() || Gate::forUser($user)->allows('viewDeveloper');
        });
    }
}
