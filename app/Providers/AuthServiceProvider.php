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
            Passport::routes();
        }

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
