<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Sealed;
use App\Models\Departement;
use App\Models\Lot;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use PDF;
use DB;

class LotController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
    
    	$data = DB::select("SELECT * FROM orders,users,agribusinesses
                    WHERE users.id= orders.user_id
                    AND agribusinesses.id='".auth()->user()->agribusiness_id."'");
    
        return view('backend.lot.index',["data"=>$data]);
    }

    public function print(Lot $lot)
    {
        $sealeds = $lot->Sealeds()->get();
    	$departement =  Departement::where('id','=',$lot->departement_id)->first();
        //$pdf = PDF::loadView('backend.lot.print', compact('sealeds','lot'))->setPaper('a4', 'landscape');
        $pdf = PDF::loadView('backend.lot.print', compact('sealeds','lot','departement'))->setPaper('a4');
        return $pdf->stream();
    }


    public function received(Lot $lot)
    {

        $lot->state = 'RECEIVED';
        $lot->update();

        return back();
    }


    public function distributed(Lot $lot)
    {

        $lot->state = 'DISTRIBUTED';
        $lot->update();

        return back();
    }

    public function sealeds(Lot $lot)
    {
        session()->put('lot_id',$lot->id);
        return view('backend.lot.sealeds', compact('lot'));
    }
}
