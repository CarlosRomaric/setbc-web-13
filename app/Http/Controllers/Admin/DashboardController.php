<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\PaiementFailed;
use App\Models\Purchase;
use App\Models\PurchaseSms;
use App\Models\Role;
use App\Models\Speculation;
use App\Models\Storage;
use App\Models\User;
use App\Models\Year;
use App\Models\YearStat;
use DB;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */

	public $year;
	public $year_id;

    public function __invoke()
    {
        $this->authorize('TABLEAU DE BORD');

    	$this->year = session()->get('year_id') === 0 ? new Year :  Year::find(session()->get('year_id'));
    	$this->year_id = session()->get('year_id');

        return view('backend.dashboard.index', ['data' => $this->formatData()]);
    }

    public function formatData()
    {
    	
        return [
            'farmers' => $this->countFarmer(),
            'quantity' => $this->quantity(),
            'agribusiness' => $this->agribusiness(),
            'total_purchase_weight'=> $this->total_purchase_weight()/1000,
            'total_purchase_sms'=> $this->total_purchase_sms(),
            'conflict'=> $this->conflict(),
            'year'=> $this->year(),
            'year_name'=> $this->year_name(),
            'total_purchase_weight_in_progress' => $this->total_purchase_weight()-$this->total_purchase_weight_receiving(),
            'total_purchase_weight_receiving' => $this->total_purchase_weight_receiving(),
            'total_purchase' => $this->total_purchase(),
            'total_purchase_delegue'=> $this->total_purchase_delegue(),
            'total_storage'=> $this->total_storage(),
            'total_delegue'=> $this->total_delegue(),
            'total_magasinier'=> $this->total_magasinier(),
            'NAN' => 0,
        	'no_sync' => $this->no_sync_purcharse() / 1000,
        	'paiement_failed_total_amount' => $this->paiementFailedTotalAmount(),
        	'solde_delegue' => $this->soldeDelegue(),
        	'agribusiness_solde' => $this->agribusinessSolde(),
        	'achat_attendue' => round($this->achat_attendue(), 2),
        	'speculations' => Speculation::all(),
        	'total_purchase_day_weight' => $this->total_purchase_day_weight() / 1000,        
			'total_purchase_month_weight' => $this->total_purchase_month_weight() / 1000
        ];
    }

    private function countFarmer()
    {
        
        if (auth()->user()->type=='CONSEIL') {
            return Farmer::all()->count();
        } else {
            return DB::select("SELECT COUNT(id) as count_farmer FROM farmers WHERE  agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->count_farmer+0;
        }
    }

    private function agribusinessSolde()
    {
        $users = auth()->user();
    	$token = $users->getToken();
    	// dd($token);
    	if ($token == false) {
        	return 'Solde indisponible';
        }
    
        $object_solde = $users->getSolde($token);
    	
    	if (!is_null($object_solde) && is_array($object_solde->object)) {
    		
        	foreach ($object_solde->object as $data) {
            
            	// dd($data);
        	
        		if ($data->isManager) {
            		return format_amount($data->balance);
            	}
        
        	}
        }
    
    	return 0;
    }


    private function soldeDelegue()
    {
        $users = auth()->user();
    	$token = $users->getToken();
    	if ($token == false) {
        	return 0;
        }
    
    	$object_solde = $users->getSolde($token);
    	
    	$solde_delegue = 0;
    
    	if (!is_null($object_solde) && is_array($object_solde->object)) {
    
        	foreach ($object_solde->object as $data) {

		        if (!$data->isManager) {
        			$solde_delegue+= $data->balance;
            	}
            }
    
        }
    
    	return $solde_delegue;
    }


    private function agribusiness()
    {
        return Agribusiness::all()->count();
    }
	
	private function achat_attendue(){
    	
        $attendue = 0;
        $achat = 0;
        
    	if(session()->get('year_id') === 0)
        	$year = new Year;
    
    	if(is_null(session()->get('year_id')))
        	$year = Year::where('state','=',1)->get()->first();
    
    	if(!is_null(session()->get('year_id')))
        	$year = $this->year;
    

        if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()):
            foreach($year->QuotaFarmers()->get() as $quota_farmer){
              $attendue += $quota_farmer->quota;
            }
    	 elseif(auth()->user()->type=="DELEGATION"):
    
    		foreach(Agribusiness::where('delegation_id','=',auth()->user()->delegation_id)->get() as $agribusiness){   
    
	             foreach($agribusiness->Farmers()->get() as $farmer){
                	$attendue += $farmer->QuotaFarmers->where('year_id',$year->id)->first()->quota ?? 0;
             	}
             }
         else:
    
    		if(!is_null(auth()->user()->agribusiness)){   
    
	             foreach(auth()->user()->agribusiness->Farmers()->get() as $farmer){
                	$attendue += $farmer->QuotaFarmers->where('year_id',$year->id)->first()->quota ?? 0;
             	}
             }
    
         endif;
    
    	if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()){
         	$achat =  DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases WHERE purchase_items.purchase_id=purchases.id AND year_id='$year->id' ")[0]->total_weight+0;
      	}
    	elseif(auth()->user()->type=="DELEGATION"){
    		$achat =  DB::select("SELECT COUNT(purchases.id) as total_purchase FROM purchases,users,years,agribusinesses WHERE  purchases.year_id= years.id AND years.state=1 
                            AND users.id=purchases.user_id AND users.agribusiness_id = agribusinesses.id AND agribusinesses.delegation_id='".auth()->user()->delegation_id."'")[0]->total_purchase+0;
    	}else{
        	 $achat = DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users WHERE purchase_items.purchase_id=purchases.id
                               AND year_id='$year->id' AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_weight+0;
      	}
	
   	 	return $attendue==0 ? 0 : ($achat/$attendue)*100;
    
    }

    private function quantity()
    {
        return 0;
    }
    
    public function year_name(){
    
    	$data = Year::where('state','=',1)->get();
        return count(Year::where('state','=',1)->get())>0 ? $data[0]->name :  '';
    }
    public function year(){

    	$data = Year::where('state','=',1)->get();
        return count(Year::where('state','=',1)->get())>0 ? date('Y',strtotime($data[0]->year)) :  '';
    }

    public function total_purchase(){
    
    	if(is_null(session()->get('year_id'))){

        	if(auth()->user()->type=='CONSEIL'){
            	return DB::select("SELECT COUNT(purchases.id) as total_purchase FROM purchases,years,speculations WHERE purchases.year_id= years.id AND years.state=1  AND years.speculation_id=speculations.id AND speculations.speculation_name='Cacao'")[0]->total_purchase+0;
        	}elseif(auth()->user()->type=='DELEGATION'){
        		return DB::select("SELECT COUNT(purchases.id) as total_purchase FROM purchases,users,years,agribusinesses,speculations WHERE  purchases.year_id= years.id AND years.state=1 
            	                AND users.id=purchases.user_id AND users.agribusiness_id = agribusinesses.id AND agribusinesses.delegation_id='".auth()->user()->delegation_id."'  AND years.speculation_id=speculations.id AND speculations.speculation_name='Cacao'")[0]->total_purchase+0;
        	}else{
            	return DB::select("SELECT COUNT(purchases.id) as total_purchase FROM purchases,users,years,speculations WHERE purchases.year_id= years.id AND years.state=1 AND users.id=purchases.user_id 
            	AND users.agribusiness_id = '".auth()->user()->agribusiness_id."' AND years.speculation_id=speculations.id AND speculations.speculation_name='Cacao'")[0]->total_purchase+0;
        	}
        
        }else {

        	if(auth()->user()->type=='CONSEIL'){
            	return DB::select("SELECT COUNT(purchases.id) as total_purchase FROM purchases,years WHERE purchases.year_id= years.id AND years.id='$this->year_id' ")[0]->total_purchase+0;
        	}elseif(auth()->user()->type=='DELEGATION'){
        		return DB::select("SELECT COUNT(purchases.id) as total_purchase FROM purchases,users,years,agribusinesses WHERE  purchases.year_id= years.id AND years.id='$this->year_id'
            	                AND users.id=purchases.user_id AND users.agribusiness_id = agribusinesses.id AND agribusinesses.delegation_id='".auth()->user()->delegation_id."'")[0]->total_purchase+0;
        	}else{
            	return DB::select("SELECT COUNT(purchases.id) as total_purchase FROM purchases,users,years WHERE purchases.year_id= years.id AND years.id='$this->year_id' AND users.id=purchases.user_id 
                                AND users.agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_purchase+0;
        	}
        
        }
    }

    private function total_purchase_weight()
    {
    
    	
    	if(is_null(session()->get('year_id'))){
        
        
	        if(auth()->user()->type=='CONSEIL'){
    	        return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,years,speculations WHERE  purchases.year_id= years.id AND years.state=1 AND purchase_items.purchase_id=purchases.id  AND years.speculation_id=speculations.id AND speculations.speculation_name='Cacao'")[0]->total_weight+0;
    	    }elseif(auth()->user()->type=='DELEGATION'){
        		return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years,agribusinesses,speculations WHERE  purchases.year_id= years.id AND years.state=1 AND purchase_items.purchase_id=purchases.id 
                            AND users.id=purchases.user_id AND users.agribusiness_id = agribusinesses.id AND agribusinesses.delegation_id='".auth()->user()->delegation_id."' AND years.speculation_id=speculations.id AND speculations.speculation_name='Cacao'")[0]->total_weight+0;
       		}else{
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years,speculations WHERE  purchases.year_id= years.id AND years.state=1 AND purchase_items.purchase_id=purchases.id 
                            AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."' AND years.speculation_id=speculations.id AND speculations.speculation_name='Cacao'")[0]->total_weight+0;
        	}
        }else{
        
	        if(auth()->user()->type=='CONSEIL'){
    	        return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,years WHERE  purchases.year_id= years.id AND years.id='$this->year_id' AND purchase_items.purchase_id=purchases.id ")[0]->total_weight+0;
    	    }elseif(auth()->user()->type=='DELEGATION'){
        		return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years,agribusinesses WHERE  purchases.year_id= years.id='$this->year_id' AND years.state=1 AND purchase_items.purchase_id=purchases.id 
                            AND users.id=purchases.user_id AND users.agribusiness_id = agribusinesses.id AND agribusinesses.delegation_id='".auth()->user()->delegation_id."'")[0]->total_weight+0;
       		}else{
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years WHERE  purchases.year_id= years.id AND years.id='$this->year_id' AND purchase_items.purchase_id=purchases.id 
                            AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_weight+0;
        	}
        }
    }

    private function total_purchase_month_weight()
    {
    
    	if(is_null(session()->get('year_id'))){
        
	        if(auth()->user()->type=='CONSEIL'){
    	        return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,years,speculations WHERE  purchases.year_id= years.id AND years.state=1 AND purchase_items.purchase_id=purchases.id AND MONTH(purchases.created_at)='".date('m')."' AND YEAR(purchases.created_at)='".date('Y')."' ")[0]->total_weight+0;
        	}elseif(auth()->user()->type=='DELEGATION'){
        		return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years,agribusinesses,speculations WHERE  purchases.year_id= years.id AND years.state=1 AND purchase_items.purchase_id=purchases.id 
                            AND users.id=purchases.user_id AND MONTH(purchases.created_at)='".date('m')."' AND YEAR(purchases.created_at)='".date('Y')."' AND users.id=purchases.user_id AND users.agribusiness_id = agribusinesses.id AND agribusinesses.delegation_id='".auth()->user()->delegation_id."' AND years.speculation_id=speculations.id AND speculations.speculation_name='Cacao'")[0]->total_weight+0;
        	}else{
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years,speculations WHERE purchases.year_id= years.id AND years.state=1 AND purchase_items.purchase_id=purchases.id 
                            AND users.id=purchases.user_id AND MONTH(purchases.created_at)='".date('m')."' AND YEAR(purchases.created_at)='".date('Y')."' AND users.agribusiness_id = '".auth()->user()->agribusiness_id."' AND years.speculation_id=speculations.id AND speculations.speculation_name='Cacao'")[0]->total_weight+0;
        	}
        
        }else{
        
	        if(auth()->user()->type=='CONSEIL'){
    	        return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,years WHERE  purchases.year_id= years.id AND years.id='$this->year_id' AND purchase_items.purchase_id=purchases.id AND MONTH(purchases.created_at)='".date('m')."' AND YEAR(purchases.created_at)='".date('Y')."' ")[0]->total_weight+0;
        	}elseif(auth()->user()->type=='DELEGATION'){
        		return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years,agribusinesses WHERE  purchases.year_id= years.id AND years.id='$this->year_id' AND purchase_items.purchase_id=purchases.id 
                            AND users.id=purchases.user_id AND MONTH(purchases.created_at)='".date('m')."' AND YEAR(purchases.created_at)='".date('Y')."' AND users.id=purchases.user_id AND users.agribusiness_id = agribusinesses.id AND agribusinesses.delegation_id='".auth()->user()->delegation_id."'")[0]->total_weight+0;
        	}else{
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years WHERE  purchases.year_id= years.id AND years.id='$this->year_id' AND purchase_items.purchase_id=purchases.id 
                            AND users.id=purchases.user_id AND MONTH(purchases.created_at)='".date('m')."' AND YEAR(purchases.created_at)='".date('Y')."' AND users.agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_weight+0;
        	}
        
        }
    }


    private function total_purchase_day_weight()
    {
    
    	if(is_null(session()->get('year_id'))){
        
        	if(auth()->user()->type=='CONSEIL'){
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,years,speculations WHERE  purchases.year_id= years.id AND years.state=1 AND purchase_items.purchase_id=purchases.id AND MONTH(purchases.created_at)='".date('m')."' AND YEAR(purchases.created_at)='".date('Y')."' AND DAY(purchases.created_at)='".date('d')."'  AND years.speculation_id=speculations.id AND speculations.speculation_name='Cacao' ")[0]->total_weight+0;
        	}elseif(auth()->user()->type=='DELEGATION'){
        		return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years,agribusinesses,speculations WHERE  purchases.year_id= years.id AND years.state=1 AND purchase_items.purchase_id=purchases.id 
                            AND MONTH(purchases.created_at)='".date('m')."' AND YEAR(purchases.created_at)='".date('Y')."' AND DAY(purchases.created_at)='".date('d')."' AND users.id=purchases.user_id AND users.agribusiness_id = agribusinesses.id AND agribusinesses.delegation_id='".auth()->user()->delegation_id."' AND years.speculation_id=speculations.id AND speculations.speculation_name='Cacao'")[0]->total_weight+0;
        	}else{
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years,speculations WHERE  purchases.year_id= years.id AND years.state=1 AND purchase_items.purchase_id=purchases.id 
                            AND MONTH(purchases.created_at)='".date('m')."' AND YEAR(purchases.created_at)='".date('Y')."' AND DAY(purchases.created_at)='".date('d')."' AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."' AND years.speculation_id=speculations.id AND speculations.speculation_name='Cacao'")[0]->total_weight+0;
        	}
        }else{
        	
        	if(auth()->user()->type=='CONSEIL'){
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,years WHERE  purchases.year_id= years.id AND years.id='$this->year_id' AND purchase_items.purchase_id=purchases.id AND MONTH(purchases.created_at)='".date('m')."' AND YEAR(purchases.created_at)='".date('Y')."' AND DAY(purchases.created_at)='".date('d')."' ")[0]->total_weight+0;
        	}elseif(auth()->user()->type=='DELEGATION'){
        		return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years,agribusinesses WHERE  purchases.year_id= years.id AND years.id='$this->year_id' AND purchase_items.purchase_id=purchases.id 
                            AND MONTH(purchases.created_at)='".date('m')."' AND YEAR(purchases.created_at)='".date('Y')."' AND DAY(purchases.created_at)='".date('d')."' AND users.id=purchases.user_id AND users.agribusiness_id = agribusinesses.id AND agribusinesses.delegation_id='".auth()->user()->delegation_id."'")[0]->total_weight+0;
        	}else{
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years WHERE  purchases.year_id= years.id AND years.id='$this->year_id' AND purchase_items.purchase_id=purchases.id 
                            AND MONTH(purchases.created_at)='".date('m')."' AND YEAR(purchases.created_at)='".date('Y')."' AND DAY(purchases.created_at)='".date('d')."' AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_weight+0;
        	}
        
        }
    }
    
    private function total_purchase_weight_in_progress()
    {
    
    	if(is_null(session()->get('year_id'))){
        
 	       if(auth()->user()->type=='CONSEIL'){
    	        return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,years,speculations WHERE  purchases.year_id= years.id AND years.state=1 AND  purchase_items.purchase_id=purchases.id   AND years.speculation_id=speculations.id AND speculations.speculation_name='Cacao'")[0]->total_weight+0;
        	}else{
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years,speculations WHERE  purchases.year_id= years.id AND years.state=1 AND purchase_items.purchase_id=purchases.id
                                AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."' AND years.speculation_id=speculations.id AND speculations.speculation_name='Cacao'")[0]->total_weight+0;
        	}
        }else{
        
 	       if(auth()->user()->type=='CONSEIL'){
    	        return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,years,speculations WHERE  purchases.year_id= years.id AND years.id='$this->year_id' AND  purchase_items.purchase_id=purchases.id")[0]->total_weight+0;
        	}else{
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years WHERE  purchases.year_id= years.id AND years.id='$this->year_id' AND purchase_items.purchase_id=purchases.id
                                AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_weight+0;
        	}
        }
    }
    
    private function total_purchase_weight_receiving()
    {
    
    	if(is_null(session()->get('year_id'))){
                            
        	if(auth()->user()->type=='CONSEIL'){
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,verified_purchase_items,years,speculations WHERE  purchases.year_id= years.id AND years.state=1 AND purchase_items.purchase_id=purchases.id 
                                AND verified_purchase_items.purchase_item_id=purchase_items.id
                                AND verified_purchase_items.status='CORRECT'  AND years.speculation_id=speculations.id AND speculations.speculation_name='Cacao'")[0]->total_weight+0;
        	}else{
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,verified_purchase_items,users,years,speculations WHERE purchase_items.purchase_id=purchases.id 
                                AND verified_purchase_items.purchase_item_id=purchase_items.id
                                AND verified_purchase_items.status='CORRECT'  AND  purchases.year_id= years.id AND years.state=1
                                AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."' AND years.speculation_id=speculations.id AND speculations.speculation_name='Cacao'")[0]->total_weight+0;
	        }
        }else{
        
        	if(auth()->user()->type=='CONSEIL'){
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,verified_purchase_items,years WHERE  purchases.year_id= years.id AND years.id='$this->year_id' AND purchase_items.purchase_id=purchases.id 
                                AND verified_purchase_items.purchase_item_id=purchase_items.id
                                AND verified_purchase_items.status='CORRECT' ")[0]->total_weight+0;
        	}else{
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,verified_purchase_items,users,years WHERE purchase_items.purchase_id=purchases.id 
                                AND verified_purchase_items.purchase_item_id=purchase_items.id
                                AND verified_purchase_items.status='CORRECT'  AND  purchases.year_id= years.id AND years.id='$this->year_id'
                                AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_weight+0;
	        }
        
        }
    }

    private function total_purchase_delegue()
    {
        // if(auth()->user()->type=='CONSEIL'){
        //     return  DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,verified_purchase_items WHERE purchase_items.purchase_id=purchases.id
        //                        AND verified_purchase_items.status='CORRECT' ")[0]->total_amount+0;
        // }else{
        //     return  DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,verified_purchase_items,users WHERE purchase_items.purchase_id=purchases.id
        //                        AND verified_purchase_items.status='CORRECT' AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_amount+0;
        // }

    	if(is_null(session()->get('year_id'))){
        
	        if(auth()->user()->type=='CONSEIL'){

    	        return  DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,years,speculations WHERE  purchases.year_id= years.id AND years.state=1 AND purchase_items.purchase_id=purchases.id AND years.speculation_id=speculations.id AND speculations.speculation_name='Cacao'")[0]->total_amount+0;
        	}else{
            
            	return  DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,users,years,speculations WHERE  purchases.year_id= years.id AND years.state=1 AND purchase_items.purchase_id=purchases.id
                               AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."' AND years.speculation_id=speculations.id AND speculations.speculation_name='Cacao'")[0]->total_amount+0;
	        }
        }else{
        
        
	        if(auth()->user()->type=='CONSEIL'){

    	        return  DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,years WHERE  purchases.year_id= years.id AND years.id='$this->year_id'AND purchase_items.purchase_id=purchases.id")[0]->total_amount+0;
        	}else{
            
            	return  DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,users,years WHERE  purchases.year_id= years.id AND years.id='$this->year_id' AND purchase_items.purchase_id=purchases.id
                               AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_amount+0;
	        }
        }
    }

    

    /*private function total_purchase_sms()
    {
    
    	if(is_null(session()->get('year_id'))){
        
        	if(auth()->user()->type=='CONSEIL'){
            	return DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,years WHERE purchase_items.purchase_id=purchases.id AND  purchases.year_id= years.id AND years.state=1
                               AND origin='OFFLINE' ")[0]->total_amount+0;
        	}else{
            	return DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,users, years WHERE purchase_items.purchase_id=purchases.id AND  purchases.year_id= years.id AND years.state=1
                               AND origin='OFFLINE' AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_amount+0;
        	}
        }else{
        
        
        	if(auth()->user()->type=='CONSEIL'){
            	return DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,years WHERE purchase_items.purchase_id=purchases.id AND  purchases.year_id= years.id AND years.id='$this->year_id'
                               AND origin='OFFLINE' ")[0]->total_amount+0;
        	}else{
            	return DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,users, years WHERE purchase_items.purchase_id=purchases.id AND  purchases.year_id= years.id AND years.id='$this->year_id'
                               AND origin='OFFLINE' AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_amount+0;
        	}
        }
    }*/

	private function total_purchase_sms()
    {
    	if (is_null(session()->get('year_id'))) {
        
                if (auth()->user()->type == 'CONSEIL') {

                        return PurchaseSms::query()
                                ->where('status', '=', 'EN ATTENTE')
                                ->whereHas('year', function($query) {
                                  $query->where('state', '=', 1);
                                })
                                ->sum('amount_push');
                } else {


                        return PurchaseSms::query()
                                ->where('status', '=', 'EN ATTENTE')
                                ->whereHas('year', function($query) {
                                  $query->where('state', '=', 1);
                                })
                                ->whereHas('user', function($query) {
                                  $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
                                })
                                ->sum('amount_push');
                }
        
        } else {

                $yearId = $this->year_id;
        
                if (auth()->user()->type == 'CONSEIL') {
                        return PurchaseSms::query()
                                ->where('status', '=', 'EN ATTENTE')
                                ->whereHas('year', function($query) use($yearId) {
                                  $query->where('id', '=', $yearId);
                                  $query->where('state', '=', 1);
                                })
                                ->sum('amount_push');
                } else {

                        return PurchaseSms::query()
                                ->where('status', '=', 'EN ATTENTE')
                                ->whereHas('year', function($query) use($yearId) {
                                  $query->where('id', '=', $yearId);
                                  $query->where('state', '=', 1);
                                })
                                ->whereHas('user', function($query) {
                                  $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
                                })
                                ->sum('amount_push');
                }
        }
    }

	public function paiementFailedTotalAmount() 
    {
    	if (auth()->user()->isAdmin()) {
    		return PaiementFailed::query()
 		   	->where('status','=','IMPAYE')
            ->sum('amount');
    	} else {
    		return PaiementFailed::query()
	    	->where('status','=','IMPAYE')
    		->whereHas('user', function($query) {
    			$query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
    		})
    		->sum('amount');
    	}
    
    
    	// if (auth()->user()->isAdmin()) {
    	// 	return Purchase::query()
    	// ->where('status','=','IMPAYE')
    	// ->sum('amount_push');
    	// } else {
    	// 	return Purchase::query()
    	// ->where('status','=','IMPAYE')
    	// 		->whereHas('user', function($query) {
    	// 			$query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
    	// })
    	// 		->sum('amount_push');
    	// }
    
//     	$amount = 0;
    
//     	foreach(auth()->user()->agribusiness->users()->get() as $data){
        
//        	   $amount += $data->purchases()
// 	        ->where('status','=','IMPAYE')
//             ->get()
//             ->reduce(function ($total, $purchase) {
//                 return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
//                         return $t + $item->amount;
//                     }, 0));
//             }, 0);
        
//         }
    
//     	return $amount;
    
    }

    /*private function no_sync_purcharse()
    {
    	if (is_null(session()->get('year_id'))) {
        
        	if (auth()->user()->type == 'CONSEIL') {
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,years WHERE purchase_items.purchase_id=purchases.id AND  purchases.year_id= years.id AND years.state=1
                               AND origin='OFFLINE' ")[0]->total_weight + 0;
        	} else {
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users, years WHERE purchase_items.purchase_id=purchases.id AND  purchases.year_id= years.id AND years.state=1
                               AND origin='OFFLINE' AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_weight + 0;
        	}
        } else {
        
        	if (auth()->user()->type == 'CONSEIL') {
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,years WHERE purchase_items.purchase_id=purchases.id AND  purchases.year_id= years.id AND years.id='$this->year_id'
                               AND origin='OFFLINE' ")[0]->total_weight + 0;
        	} else {
            	return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users, years WHERE purchase_items.purchase_id=purchases.id AND  purchases.year_id= years.id AND years.id='$this->year_id'
                               AND origin='OFFLINE' AND users.id=purchases.user_id AND users.agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_weight + 0;
        	}
        }
    }*/

	private function no_sync_purcharse()
    {
    	if (is_null(session()->get('year_id'))) {
        
                if (auth()->user()->type == 'CONSEIL') {

                        return PurchaseSms::query()
                                ->whereNull('purchase_id')
                                ->whereHas('year', function($query) {
                                  $query->where('state', '=', 1);
                                })
                                ->sum('quantity');
                } else {


                        return PurchaseSms::query()
                                ->whereNull('purchase_id')
                                ->whereHas('year', function($query) {
                                  $query->where('state', '=', 1);
                                })
                                ->whereHas('user', function($query) {
                                  $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
                                })
                                ->sum('quantity');
                }
        } else {

                $yearId = $this->year_id;
        
                if (auth()->user()->type == 'CONSEIL') {
                        return PurchaseSms::query()
                                ->whereNull('purchase_id')
                                ->whereHas('year', function($query) use($yearId) {
                                  $query->where('id', '=', $yearId);
                                  $query->where('state', '=', 1);
                                })
                                ->sum('quantity');
                } else {

                        return PurchaseSms::query()
                                ->whereNull('purchase_id')
                                ->whereHas('year', function($query) use($yearId) {
                                  $query->where('id', '=', $yearId);
                                  $query->where('state', '=', 1);
                                })
                                ->whereHas('user', function($query) {
                                  $query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
                                })
                                ->sum('quantity');
                }
        }
    }

    private function conflict()
    {
        return 0;
    }

    
    public function total_storage(){

        if(auth()->user()->type=='CONSEIL'){
            return Storage::all()->count();
        }else{
            return DB::select("SELECT COUNT(id) as total_storage FROM storages WHERE  agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_storage+0;
        }
    }
    
    public function total_delegue(){

        if(auth()->user()->type=='CONSEIL'){
            return DB::select("SELECT count(id) as total_delegue FROM users WHERE  `type`='DELEGUE' ")[0]->total_delegue+0;
        }else{
            return DB::select("SELECT count(id) as total_delegue FROM users WHERE  `type`='DELEGUE' AND agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_delegue+0;
        }
    }
    
    public function total_magasinier(){

        if(auth()->user()->type=='CONSEIL'){
            return DB::select("SELECT count(id) as total_magasinier FROM users WHERE  `type`='MAGASINIER' ")[0]->total_magasinier+0;
        }else{
            return DB::select("SELECT count(id) as total_magasinier FROM users WHERE  `type`='MAGASINIER' AND agribusiness_id = '".auth()->user()->agribusiness_id."'")[0]->total_magasinier+0;
        }
    }


	public function year_stat(Year $year)
    {	
    	$year_stat = YearStat::where('year_id','=',$year->id)->first();
        return view('backend.dashboard.year',compact('year','year_stat'));
    }


	public function dashboard_speculation(Request $request)
    {	
    	$year = Year::where([['speculation_id','=',$request->speculation_id],['state','=',1]])->first();
   		session()->put('speculation_id',$request->speculation_id);
    
    	if(!is_null($year)){
	        session()->put('year_id',$year->id);
	        session()->put('year_purchase_id',$year->id);
        }else{
	        session()->put('year_id',0);
	        session()->put('year_purchase_id',0);
        }
    
    	return redirect()->back();
    }
    
}
