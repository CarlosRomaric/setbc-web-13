<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Delegation;
use Illuminate\Http\Request;

class KpiStatisticsController extends Controller
{
    public function index()
    {

        $this->authorize('STATISTIQUES KPI');

        $delegations = Delegation::orderBy('delegation_name')->get();

        // Get cooperative codes from config
        $pushAgriCooperatives = config('cooperatives.push_agri_2025', []);

        return view('backend.kpi-statistics.index', compact('delegations', 'pushAgriCooperatives'));
    }
}
