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

        return view('backend.kpi-statistics.index', compact('delegations'));
    }
}
