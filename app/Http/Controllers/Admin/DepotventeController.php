<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Models\Depotvente;
use Illuminate\Support\Facades\Auth;
use App\Actions\GetSelectedYear;

class DepotventeController extends Controller
{
    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */

    public $year;
	public $year_id;

    

    public function index(){

        $this->year = (new GetSelectedYear())->run();
        $this->year_id = $this->year->id;
        session()->put('yearCurrent', $this->year);
        session()->put('yearId', $this->year_id);

        $depotventes = Depotvente::where('agribusiness_id','=',auth()->user()->agribusiness->id)
                        ->where('status','=',0)
                        ->with('purchase')
                        ->whereHas('purchase', function($query){
                            $query->where('year_id','=',$this->year_id);
                        })->get();

        //$depotventes = Depotvente::where('agribusiness_id','=',auth()->user()->agribusiness->id)->get();

        $montantTotal = format_amount($depotventes->reduce(function($total, $depotventesItem){
            return $total + $depotventesItem->purchase->purchaseItems->reduce(function ($total, $item) {
                return $total + $item->amount;
            }, 0);
        }, 0)). ' FCFA';


        $quantiteTotal = ($depotventes->reduce(function($total, $depotventesItem){
            return $total + $depotventesItem->purchase->purchaseItems->reduce(function ($total, $item) {
                return $total + $item->weight;
            }, 0);
        }, 0)/1000). 'T';

        $currentUser = Auth::user();
        session()->put('currentUser',$currentUser);
        return view('backend.depot-vente.index', compact('currentUser','montantTotal','quantiteTotal'));
    }

    public  function paiementDepotVente(Depotvente $depotvente, Request $request){
           return 'bonjour'; 
    }   
}
