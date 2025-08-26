<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class MonitoringDashboardController extends Controller
{
    /**
     * Display the monitoring dashboard
     *
     * @param Request $request
     * @return \Illuminate\Contracts\View\View
     */
    public function index(Request $request)
    {
        $this->authorize('MONITORING DASHBOARD');

        return view('admin.monitoring.dashboard');
    }
}
