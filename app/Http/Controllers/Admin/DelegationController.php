<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use PDF;

class DelegationController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
        return view('backend.delegation.index');
    }

    public function sealeds(Lot $lot)
    {
        // session()->put('lot_id',$lot->id);
        // return view('backend.lot.sealeds', compact('lot'));
    }
}
