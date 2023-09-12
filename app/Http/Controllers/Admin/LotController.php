<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Departement;
use App\Models\Lot;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;

class LotController extends Controller
{

    /**
     * @return Application|Factory|View
     */
    public function index()
    {
        return view('backend.lot.index');
    }

    public function print(Lot $lot)
    {
        $sealeds = $lot->sealeds()->get();
    	$departement = Departement::where('id', '=', $lot->departement_id)->first();

        $pdf = \PDF::loadView('backend.lot.print', compact('sealeds','lot', 'departement'))->setPaper('a4');
        return $pdf->stream();
    }

    public function received(Lot $lot)
    {
        $lot->update([
            'state' => 'RECEIVED'
        ]);

        return back();
    }

    public function distributed(Lot $lot)
    {
        $lot->update([
            'state' => 'DISTRIBUTED'
        ]);

        return back();
    }

    public function sealeds(Lot $lot)
    {
        session()->put('lot_id', $lot->id);
        
        return view('backend.lot.sealeds', compact('lot'));
    }
}
