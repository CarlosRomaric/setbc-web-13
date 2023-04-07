<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plot;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;

class PlotController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
        $this->authorize('PARCELLE LISTE');

        return view('backend.plot.index');
    }

    /**
     * @param Plot $plot
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function show(Plot $plot)
    {
        $this->authorize('PARCELLE DETAIL');

        return view('backend.plot.show', compact('plot'));
    }

}
