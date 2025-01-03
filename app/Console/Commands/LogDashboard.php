<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Dashboard;
use Illuminate\Support\Facades\Log;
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
use Laravel\Nova\Http\Requests\NovaRequest;

class LogDashboard extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'dashboard:log';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Log all values that appear on the dashboard';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $request = NovaRequest::create('/', 'GET', [
            'timezone' => 'UTC',
            'range' => 'TODAY',
        ]);

        $metrics = [
            'DemandeCooperative' => (new DemandeCooperative())->calculate($request)->value,
            'DemandeDelegue' => (new DemandeDelegue())->calculate($request)->value,
            'NewRechargement' => (new NewRechargement())->calculate($request)->value,
            'NewPurchases' => (new NewPurchases())->calculate($request)->value,
            'PurchaseSum' => (new PurchaseSum())->calculate($request)->value,
            'SumRechargement' => (new SumRechargement())->calculate($request)->value,
            'RechargementBank' => (new RechargementBank())->calculate($request)->value,
            'PaiementFailed' => (new PaiementFailed())->calculate($request)->value,
            'NombreRechargementBanque' => (new NombreRechargementBanque())->calculate($request)->value,
            'NombreRechargementPOS' => (new NombreRechargementPOS())->calculate($request)->value,
            'NombreRechargementBanqueValides' => (new NombreRechargementBanqueValides())->calculate($request)->value,
            'MontantRechargeBank' => (new MontantRechargeBank())->calculate($request)->value,
            'MontantRechargePOS' => (new MontantRechargePOS())->calculate($request)->value,
            'ProducteursTransactes' => (new ProducteursTransactes())->calculate($request)->value,
            'CooperativesTransactes' => (new CooperativesTransactes())->calculate($request)->value,
            'MontantEspeces' => (new MontantEspeces())->calculate($request)->value,
        ];

        $dashboard = Dashboard::create(['stats' => $metrics]);

        Log::info('Dashboard Data:', $dashboard->toArray());

        $this->info('Dashboard data has been logged.');

        return 0;
    }
}
