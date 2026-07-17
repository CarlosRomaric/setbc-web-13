<?php

namespace App\Providers;

use App\Services\Sms\PanelysSmsGateway;
use App\Services\Sms\SmsGateway;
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
        /**
         * « Quand quelqu'un demande un SmsGateway, donne-lui la passerelle Panelys. »
         *
         * C'est l'unique ligne qui relie l'interface à son implémentation réelle.
         * Le jour où l'on change de fournisseur de SMS, on écrit une classe qui
         * implémente SmsGateway et on remplace PanelysSmsGateway ici : rien
         * d'autre ne bouge dans l'application.
         *
         * Les tests, eux, remplacent ce lien par un faux (voir
         * Tests\Support\FakeSmsGateway) : aucun SMS réel n'est jamais envoyé — ni
         * facturé — pendant la suite de tests.
         */
        $this->app->bind(SmsGateway::class, PanelysSmsGateway::class);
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
