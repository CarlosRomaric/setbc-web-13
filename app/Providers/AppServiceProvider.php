<?php

namespace App\Providers;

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
        //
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
