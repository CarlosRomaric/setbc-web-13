<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Models\Depotvente;
use Illuminate\Support\Facades\Auth;

class DepotventeController extends Controller
{
    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index(){
        $depotventes = Depotvente::all();

        $montantTotal = format_amount($depotventes->reduce(function($total, $depotventesItem){
            return $total + $depotventesItem->purchase->purchaseItems->reduce(function ($total, $item) {
                return $total + $item->amount;
            }, 0);
        }, 0)). ' FCFA';


        $quantiteTotal = $depotventes->reduce(function($total, $depotventesItem){
            return $total + $depotventesItem->purchase->purchaseItems->reduce(function ($total, $item) {
                return $total + $item->weight;
            }, 0);
        }, 0). ' Kg';

        $currentUser = Auth::user();
        session()->put('currentUser',$currentUser);
        return view('backend.depot-vente.index', compact('currentUser','montantTotal','quantiteTotal'));
    }
}
