<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class KpiStatisticsController extends Controller
{
    public function index()
    {
        $this->authorize('TABLEAU DE BORD');

        return view('backend.kpi-statistics.index');
    }
}
