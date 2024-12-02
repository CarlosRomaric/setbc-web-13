<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agribusiness;
use App\Models\Year;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;

class PurchaseController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index(Year $year)
    {
       
    	$save = $year;
        $this->authorize('ACHAT HISTORIQUE');
    
    	$agribusiness_name = '';

        //dd(session()->get('agribusiness_id'));
        if(!is_null(session()->get('agribusiness_id'))){
        	$agribusiness = Agribusiness::find(session()->get('agribusiness_id'));
	        $agribusiness_name = $agribusiness->name;
            $agribusiness_id = $agribusiness->id;
        }
        
    	$year = Year::where('state','=',1)->first();
    	$path = $year->name.' / '.date('Y',strtotime($year->year)).' / ';
    
        if(!is_null($save->id)){
    		$year = $save;
	    	$path = $year->name.' / '.date('Y',strtotime($year->year)).' / ';
        	session()->put('year_id',$year->id);
        }else{
        	session()->put('year_id',null);
        }
        
        
        if(!is_null(session()->get('agribusiness_id'))){
            return view('backend.purchase.index',compact('agribusiness_name','path', 'agribusiness_id'));
        }else{
            return view('backend.purchase.index');
        }
       
    }


    public function campaign(Year $year)
    {
       
        
        if(!is_null(session()->get('agribusiness_id'))){
        	$agribusiness = Agribusiness::find(session()->get('agribusiness_id'));
	        $agribusiness_name = $agribusiness->name;
            $agribusiness_id = $agribusiness->id;
        }

        $path = $year->name.' / '.date('Y',strtotime($year->year)).' / ';
        
        view()->share('campagne', $year);
       
        if(!is_null(session()->get('agribusiness_id'))){
            return view('backend.purchase.year',compact('agribusiness_name','path', 'agribusiness_id', 'year'));
        }else{
            return view('backend.purchase.year', compact('year'));
        }

    }



    /**
     * @param Purchase $purchase
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function show(Purchase $purchase, $code=null)
    {
        $this->authorize('ACHAT DETAIL');
        return view('backend.purchase.show', compact('purchase','code'));
    }


    public function purchaseUser(User $user)
    {
        session()->put('user_id',$user->id);
    
        $agribusiness = Agribusiness::find($user->agribusiness_id);
	    $user_name = $user->lastname.' '.$user->firstname;
	    $user_type = $user->type;
    
    	$year = Year::where('state','=',1)->first();
    	$path = $year->name.' / '.date('Y',strtotime($year->year)).' / ';
    
        return view('backend.purchase.purchase-user', compact('user','user_name','user_type','path'));
    }

    public function calculatePurchaseWeight($month, $year)
    {
        $weight = Purchase::statPurchaseWeightByMonth($month, $year);
        return response()->json(['weight' => $weight]);
    }

    public function calculatePurchaseAmount($month, $year)
    {
        $amount = Purchase::statPurchaseAmountByMonth($month, $year);
        return response()->json(['amount' => $amount]);
    }

    public function calculatePurchaseWeightByDelegation()
    {
        $data = Purchase::statPurchaseWeightByDelegation();
        return response()->json(['data' => $data]);
    }

}
