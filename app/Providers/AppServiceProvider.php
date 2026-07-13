<?php

namespace App\Providers;

use App\Services\Auth\LoginGuard;
use App\Services\Auth\Rules\DeactivatedAccountRule;
use App\Services\Auth\Rules\DisabledAgribusinessRule;
use App\Services\Auth\Rules\ForbiddenRoleRule;
use App\Services\Signup\RedisSignupDraftRepository;
use App\Services\Signup\SignupDraftRepository;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Règles d'accès à l'espace d'administration, appliquées dans cet ordre.
        // Ajouter un motif de refus = créer une LoginRule et l'ajouter ici.
        $this->app->bind(LoginGuard::class, function ($app) {
            return new LoginGuard([
                $app->make(DisabledAgribusinessRule::class),
                $app->make(DeactivatedAccountRule::class),
                $app->make(ForbiddenRoleRule::class),
            ]);
        });

        // Brouillons d'inscription : les tests peuvent substituer une implémentation
        // en mémoire, sans Redis.
        $this->app->bind(SignupDraftRepository::class, RedisSignupDraftRepository::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // Enregistrer le composant Livewire pour les types d'achat
        Livewire::component('purchase.purchase-evolution-chart', \App\Http\Livewire\Purchase\PurchaseEvolutionChart::class);
    }
}
