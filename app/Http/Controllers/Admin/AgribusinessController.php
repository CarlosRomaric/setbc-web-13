<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use App\Models\Agribusiness;
use App\Models\AgribusinessSign;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\Year;
use App\Models\Purchase;
use App\Models\Storage;
use App\Models\PurchaseSms;
use App\Models\Role;

use DB;
use Illuminate\Http\Request;

class AgribusinessController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */

    private $agribusiness;

    public function index(Delegation $delegation)
    {
        $this->authorize('COOPERATIVE LISTE');

        session()->put('delegation_id',$delegation->id);
        return view('backend.agribusiness.index',compact('delegation'));
    }

    public function agribusinesses_sign()
    {
        $this->authorize('DEMANDE COOPERATIVE LISTE');

        // //session()->put('delegation_id',$delegation->id);
        // $agribusinesses_sign = AgribusinessSign::orderBy('created_at','DESC')->get();
        // //dd($agribusinesses_sign);
        return view('backend.agribusiness-sign.index');
    }

    public function show(Agribusiness $agribusiness)
    {
        $this->authorize('COOPERATIVE LISTE');
        $this->agribusiness = $agribusiness;

        session()->put('agribusiness_id',$agribusiness->id);
        return view('backend.agribusiness.show', ['data' => $this->formatData()]);
    }

    public function formatData()
    {
        return [
            "agribusiness"=> $this->agribusiness,
            'farmers' => $this->countFarmer(),
            'quantity' => $this->quantity(),
            'agribusiness' => $this->agribusiness(),
            'total_purchase_weight'=> $this->total_purchase_weight()/1000,
            'total_purchase_sms'=> $this->total_purchase_sms(),
            'conflict'=> $this->conflict()/1000,
            'year'=> $this->year(),
            'total_purchase_weight_in_progress' => ($this->total_purchase_weight()-$this->total_purchase_weight_receiving())/10000,
            'total_purchase_weight_receiving' => $this->total_purchase_weight_receiving()/10000,
            'total_purchase' => $this->total_purchase(),
            'total_purchase_delegue'=> $this->total_purchase_delegue(),
            'total_storage'=> $this->total_storage(),
            'total_delegue'=> $this->total_delegue(),
            'year_name'=> $this->year_name(),
            'year'=> $this->year(),
        	'no_sync'=>$this->no_sync_purchase()/1000,
        	'agribusiness_solde'=>$this->agribusinessSolde(),
            'total_magasinier'=> $this->total_magasinier(),
            'agribusiness_name'=> $this->agribusiness->name,
            'NAN'=>0
        ];
    }

    private function countFarmer()
    {
        return DB::select("SELECT COUNT(id) as count_farmer FROM farmers WHERE  agribusiness_id = '".$this->agribusiness->id."'")[0]->count_farmer+0;
    }

    private function agribusinessSolde()
    {
    	$token = $this->agribusiness->getToken();
    
    	if($token==false)
    		return 'Solde indisponible';
    
    	$object_solde = $this->agribusiness->getSolde($token);
    
    	if(!is_null($object_solde) && is_array($object_solde->object)){
    
    		foreach($object_solde->object as $data){
        	
        		if($data->isManager){
            	
            		return format_amount($data->balance);
            	}
        
        	}
        }
    
    	return 0;
    }

    private function agribusiness()
    {
        return Agribusiness::all()->count();
    }

    private function quantity()
    {
        return 0;
    }
    
    public function year_name()
    {
    	$data = Year::where('state','=',1)->get();
        return count(Year::where('state','=',1)->get())>0 ? $data[0]->name :  '';
    }

    public function year()
    {
    	$data = Year::where('state','=',1)->get();
        return count(Year::where('state','=',1)->get())>0 ? date('Y',strtotime($data[0]->year)) :  '';
    }

    public function total_purchase()
    {	
        if(is_null(session()->get('year_id'))){
        	return DB::select("SELECT COUNT(purchases.id) as total_purchase FROM purchases,users,years WHERE  purchases.year_id= years.id AND years.state=1 AND users.id=purchases.user_id 
                            AND users.agribusiness_id = '".$this->agribusiness->id."'")[0]->total_purchase+0;
        }else{
        	return DB::select("SELECT COUNT(purchases.id) as total_purchase FROM purchases,users,years WHERE  purchases.year_id= years.id AND years.id='".session()->get('year_id')."' AND users.id=purchases.user_id 
                            AND users.agribusiness_id = '".$this->agribusiness->id."'")[0]->total_purchase+0;
        }
    }

    private function total_purchase_weight()
    {
    
        if(is_null(session()->get('year_id'))){
	        return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years WHERE  purchases.year_id= years.id AND years.state=1 AND purchase_items.purchase_id=purchases.id 
                        AND users.id=purchases.user_id AND users.agribusiness_id = '".$this->agribusiness->id."'")[0]->total_weight+0;
        }else{
	        return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years WHERE  purchases.year_id= years.id AND years.id='".session()->get('year_id')."' AND purchase_items.purchase_id=purchases.id 
                        AND users.id=purchases.user_id AND users.agribusiness_id = '".$this->agribusiness->id."'")[0]->total_weight+0;
        }
    }
    
    private function total_purchase_weight_in_progress()
    {

        if(is_null(session()->get('year_id'))){
	        return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years WHERE purchase_items.purchase_id=purchases.id
                                AND users.id=purchases.user_id AND  purchases.year_id= years.id AND years.state=1 AND users.agribusiness_id = '".$this->agribusiness->id."'")[0]->total_weight+0;
        }else{
	        return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years WHERE purchase_items.purchase_id=purchases.id
                                AND users.id=purchases.user_id AND  purchases.year_id= years.id AND years.id='".session()->get('year_id')."' AND users.agribusiness_id = '".$this->agribusiness->id."'")[0]->total_weight+0;
        }
        
    }
    
    private function total_purchase_weight_receiving()
    { 
      
        if(is_null(session()->get('year_id'))){
	        return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,verified_purchase_items,users,years WHERE purchase_items.purchase_id=purchases.id 
                            AND verified_purchase_items.purchase_item_id=purchase_items.id
                            AND verified_purchase_items.status='CORRECT' AND  purchases.year_id= years.id AND years.state=1
                            AND users.id=purchases.user_id AND users.agribusiness_id = '".$this->agribusiness->id."'")[0]->total_weight+0;
        }else{
	        return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,verified_purchase_items,users,years WHERE purchase_items.purchase_id=purchases.id 
                            AND verified_purchase_items.purchase_item_id=purchase_items.id
                            AND verified_purchase_items.status='CORRECT' AND  purchases.year_id= years.id AND years.id='".session()->get('year_id')."'
                            AND users.id=purchases.user_id AND users.agribusiness_id = '".$this->agribusiness->id."'")[0]->total_weight+0;
        }
    }

    private function total_purchase_delegue()
    {
        if(is_null(session()->get('year_id'))){
	        return  DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,users,years WHERE purchase_items.purchase_id=purchases.id AND  purchases.year_id= years.id AND years.state=1
                            AND users.id=purchases.user_id AND users.agribusiness_id = '".$this->agribusiness->id."'")[0]->total_amount+0;
        }else{
	        return  DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,users,years WHERE purchase_items.purchase_id=purchases.id AND  purchases.year_id= years.id AND years.id='".session()->get('year_id')."'
                            AND users.id=purchases.user_id AND users.agribusiness_id = '".$this->agribusiness->id."'")[0]->total_amount+0;
        }
    }

    

    // private function total_purchase_sms()
    // {
    //     if(is_null(session()->get('year_id'))){
    // return DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,users,years WHERE purchase_items.purchase_id=purchases.id AND  purchases.year_id= years.id AND years.state=1
    //                         AND origin='OFFLINE' AND users.id=purchases.user_id AND users.agribusiness_id = '".$this->agribusiness->id."'")[0]->total_amount+0;
    //     }else{
    // return DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,users,years WHERE purchase_items.purchase_id=purchases.id AND  purchases.year_id= years.id AND years.id='".session()->get('year_id')."'
    //                         AND origin='OFFLINE' AND users.id=purchases.user_id AND users.agribusiness_id = '".$this->agribusiness->id."'")[0]->total_amount+0;
    //     }
    // }

	private function total_purchase_sms()
    {
    	return PurchaseSms::query()
                    ->where('status', '=', 'EN ATTENTE')
                    ->whereHas('year', function($query) {
                        $query->when(!is_null(session()->get('year_id')), function($query) {
                            $query->where('id', '=', session()->get('year_id'));
                       	}, function($query) {
                         	$query->where('state', '=', 1);
                    	});
                    })
                     ->when(!in_array(auth()->user()->type, ['CONSEIL', 'DEVELOPER', 'PANELYS']), function ($query) {
                        $query->whereHas('user', function($query) {
                            $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
                        });
                   })
                   ->sum('amount_push');
    }


    // private function no_sync_purchase()
    // {
    //     if(is_null(session()->get('year_id'))){
    // return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years WHERE purchase_items.purchase_id=purchases.id AND  purchases.year_id= years.id AND years.state=1
    //                         AND origin='OFFLINE' AND users.id=purchases.user_id AND users.agribusiness_id = '".$this->agribusiness->id."'")[0]->total_weight+0;
    //     }else{
    // return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years WHERE purchase_items.purchase_id=purchases.id AND  purchases.year_id= years.id AND years.id='".session()->get('year_id')."'
    //                         AND origin='OFFLINE' AND users.id=purchases.user_id AND users.agribusiness_id = '".$this->agribusiness->id."'")[0]->total_weight+0;
    //     }
    // }

	private function no_sync_purchase()
    {
    	return PurchaseSms::query()
                  ->whereNull('purchase_id')
                  ->whereHas('year', function($query) {
                    	$query->when(!is_null(session()->get('year_id')), function($query) {
                       		$query->where('id', '=', session()->get('year_id'));
                  		}, function($query) {
                       		$query->where('state', '=', 1);
                    	});
                 })
                 ->when(!in_array(auth()->user()->type, ['CONSEIL', 'DEVELOPER', 'PANELYS']), function ($query) {
                      $query->whereHas('user', function($query) {
                         $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
                     });
                 })
                 ->sum('quantity');
    }

    private function conflict()
    {
        return 0;
    }

    public function total_storage()
    {
        return DB::select("SELECT COUNT(id) as total_storage FROM storages WHERE agribusiness_id = '".$this->agribusiness->id."'")[0]->total_storage+0;
    }
    
    public function total_delegue()
    {
        return DB::select("SELECT count(id) as total_delegue FROM users WHERE  `type`='DELEGUE' AND agribusiness_id = '".$this->agribusiness->id."'")[0]->total_delegue+0;
    }
    
    public function total_magasinier()
    {
        return DB::select("SELECT count(id) as total_magasinier FROM users WHERE  `type`='MAGASINIER' AND agribusiness_id = '".$this->agribusiness->id."'")[0]->total_magasinier+0;
    }

    public function status(Agribusiness $agribusiness)
    {
        $agribusiness->status = $agribusiness->status == 0 ? 1 : 0;
        $agribusiness->update();

        return redirect()->back();
    }

 
    
    
}
