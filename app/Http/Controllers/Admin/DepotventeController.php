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



    // public function index(){

    //     $this->year = (new GetSelectedYear())->run();
    //     $this->year_id = $this->year->id;
    //     session()->put('yearCurrent', $this->year);
    //     session()->put('yearId', $this->year_id);

    //     $depotventes = Depotvente::where('agribusiness_id','=',auth()->user()->agribusiness->id)
    //                     ->where('status','=',0)
    //                     ->with(['purchase' => function($query) {
    //                         $query->where('year_id', $this->year_id);
    //                     }, 'purchase.purchaseItems:id,purchase_id,amount,weight'])
    //                     ->whereHas('purchase', function($query){
    //                         $query->where('year_id','=',$this->year_id);
    //                     })->get();

    //     // Calculer les totaux de manière plus efficace
    //     $montantTotal = 0;
    //     $quantiteTotal = 0;

    //     foreach ($depotventes as $depotvente) {
    //         if ($depotvente->purchase) {
    //             foreach ($depotvente->purchase->purchaseItems as $item) {
    //                 $montantTotal += $item->amount;
    //                 $quantiteTotal += $item->weight;
    //             }
    //         }
    //     }

    //     $montantTotal = format_amount($montantTotal) . ' FCFA';
    //     $quantiteTotal = ($quantiteTotal / 1000) . 'T';

    //     $currentUser = Auth::user();
    //     session()->put('currentUser',$currentUser);
    //     return view('backend.depot-vente.index', compact('currentUser','montantTotal','quantiteTotal'));
    // }

    public function index()
    {
        $agribusiness = auth()->user()->agribusiness;

        // 🔥 même logique que la méthode limite
        $quantiteTotal = Depotvente::where('depotventes.agribusiness_id', $agribusiness->id)
            ->where('depotventes.status', 0)
            ->join('purchases', 'depotventes.purchase_id', '=', 'purchases.id')
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->sum('purchase_items.weight');

        $montantTotal = Depotvente::where('depotventes.agribusiness_id', $agribusiness->id)
            ->where('depotventes.status', 0)
            ->join('purchases', 'depotventes.purchase_id', '=', 'purchases.id')
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->sum('purchase_items.amount');

        // 🎯 formatage
        $montantTotal = format_amount($montantTotal) . ' FCFA';
        $quantiteTotal = ($quantiteTotal / 1000) . 'T';

        $currentUser = Auth::user();
        session()->put('currentUser', $currentUser);

        return view(
            'backend.depot-vente.index',
            compact('currentUser', 'montantTotal', 'quantiteTotal')
        );
    }


    public  function paiementDepotVente(Depotvente $depotvente, Request $request){
           return 'bonjour';
    }
}
