<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Nova\Cards\Help;
use Laravel\Nova\Nova;
use Laravel\Nova\NovaApplicationServiceProvider;
use Log;
use App\Nova\Metrics\DemandeCooperative;
use App\Nova\Metrics\DemandeDelegue;
use App\Nova\Metrics\NewRechargement;
use App\Nova\Metrics\NewPurchases;
use App\Nova\Metrics\PurchaseSum;
use App\Nova\Metrics\SumRechargement;
use App\Nova\Metrics\RechargementBank;
use App\Nova\Metrics\PaiementFailed;
use App\Nova\Metrics\NombreRechargementBanque;
use App\Nova\Metrics\NombreRechargementPOS;
use App\Nova\Metrics\NombreRechargementBanqueValides;
use App\Nova\Metrics\MontantRechargeBank;
use App\Nova\Metrics\MontantRechargePOS;
use App\Nova\Metrics\ProducteursTransactes;
use App\Nova\Metrics\CooperativesTransactes;
use App\Nova\Metrics\MontantEspeces;
use App\Nova\Metrics\CooperativeScoringOverview;
use App\Nova\Metrics\TotalScoredTransactions;
use App\Nova\Metrics\TopPerformingCooperatives;

class NovaServiceProvider extends NovaApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        parent::boot();
    }

    /**
     * Register the Nova routes.
     *
     * @return void
     */
    protected function routes()
    {
        Nova::routes()
                ->withAuthenticationRoutes()
                ->withPasswordResetRoutes()
                ->register();
    }

    /**
     * Register the Nova gate.
     *
     * This gate determines who can access Nova in non-local environments.
     *
     * @return void
     */
    protected function gate()
    {
        Gate::define('viewNova', function ($user) {
            return in_array($user->username,[
                'kone','eric','selma','nadou','cto','conseilcc','lamine','rodrigue'
            ]);
            return true;
        });
    }

    /**
     * Get the cards that should be displayed on the default Nova dashboard.
     *
     * @return array
     */
    protected function cards()
    {
        return [
            new DemandeCooperative,
            new DemandeDelegue,
            new RechargementBank,
            new NewPurchases,
            new PurchaseSum,
            new SumRechargement,
            new PaiementFailed,
            new NombreRechargementBanque,
            new NombreRechargementPOS,
            new NombreRechargementBanqueValides,
            new MontantRechargeBank,
            new MontantRechargePOS,
            new ProducteursTransactes,
            new CooperativesTransactes,
            new MontantEspeces,
            new CooperativeScoringOverview,
            new TotalScoredTransactions,
            new TopPerformingCooperatives
        ];
    }

    /**
     * Get the extra dashboards that should be displayed on the Nova dashboard.
     *
     * @return array
     */
    protected function dashboards()
    {
        return [
            // new \App\Nova\Dashboards\ScoringDashboard,
        ];
    }

    /**
     * Get the tools that should be listed in the Nova sidebar.
     *
     * @return array
     */
    public function tools()
    {
        return [
            new \Setbc\ExportCooperative\ExportCooperative,
            new \Setbc\ExportTransaction\ExportTransaction,
            new \Setbc\CooperativeGroup\CooperativeGroup,
            new \Setbc\ExportProducteurPreregistre\ExportProducteurPreregistre,
        ];
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }
}
