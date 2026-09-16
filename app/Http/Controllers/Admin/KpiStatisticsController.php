<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Delegation;
use App\Models\Agribusiness;
use App\Services\Statistics\CurrentCampaign;
use Illuminate\Http\Request;

class KpiStatisticsController extends Controller
{
    public function index()
    {

        $this->authorize('STATISTIQUES KPI');

        $delegations = Delegation::orderBy('delegation_name')->get();

        // Get cooperative codes from config
        $pushAgriCooperatives = config('cooperatives.push_agri_2025', []);

        // Campagne principale en cours, affichée en tête du graphe d'évolution
        $campaign = CurrentCampaign::main();

        return view('backend.kpi-statistics.index', compact('delegations', 'pushAgriCooperatives', 'campaign'));
    }

    public function cooperativeDetails($id, Request $request)
    {
        $this->authorize('STATISTIQUES KPI');

        $cooperative = Agribusiness::findOrFail($id);

        // Get period from request or use today as default
        $period = $request->get('period', 'today');
        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');

        return view('backend.kpi-statistics.cooperative-details', compact('cooperative', 'period', 'startDate', 'endDate'));
    }
}
