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
       
    	$this->year = (session()->get('year_id') === 0 || is_null(session()->get('year_id')) ) ? Year::where([['state',1],['speculation_id',Speculation::where('speculation_name','Cacao')->first()->id]])->first() :  Year::find(session()->get('year_id'));
        $year_id = $this->year->id;
        return view('backend.dashboard.index', ['data' => $this->formatData()]);
    }

    public function formatData()
    {
    	
        return [
            'total_purchase_weight'=> $this->total_purchase_weight()/1000,
            'total_purchase_sms'=> $this->total_purchase_sms(),
            'year'=> $this->year(),
            'year_name'=> $this->year_name(),
            'total_purchase' => $this->total_purchase(),
            'total_purchase_delegue'=> $this->total_purchase_delegue(),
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

    private function agribusinessSolde()
    {
        $users = auth()->user();
    	$token = $users->getToken();

    	if ($token == false) {
        	return 'Solde indisponible';
        }
    
        $object_solde = $users->getSolde($token);
    	
    	if (!is_null($object_solde) && is_array($object_solde->object)) {
    		
        	foreach ($object_solde->object as $data) {
        	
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

            $achat = $year->purchases->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
            }, 0);

      	}
    	elseif(auth()->user()->type=="DELEGATION"){

            $achat = auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                                return $t + $item->weight;
                            }, 0));
                    }, 0);
                }, 0);
            }, 0);

    	}
        
   	 	return $attendue==0 ? 0 : ($achat/$attendue)*100;
    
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
    
        if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()){

            return $this->year->purchases->count();

        }elseif(auth()->user()->type=='DELEGATION'){

            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases->reduce(function ($total, $purchase) {
                        return $purchase->year_id == $this->year->id ? 1 : 0;
                    }, 0);
                }, 0);
            }, 0);

        }else{
            
            return auth()->user()->agribusiness->users->reduce(function ($total, $users) {
                return $total + $users->purchases->reduce(function ($total, $purchase) {
                    return $purchase->year_id == $this->year->id ? 1 : 0;
                }, 0);
            }, 0);
        }
        
    }

    private function total_purchase_weight()
    {
    
        if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()){

            return $this->year->purchases->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0);

        }elseif(auth()->user()->type=='DELEGATION'){

            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);

        }else{
            
            return auth()->user()->agribusiness->users->reduce(function ($total, $users) {
                return $total + $users->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
                }, 0);
            }, 0);
        }
    }

    private function total_purchase_month_weight()
    {
    
        if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()){

            return $this->year->purchases()->whereYear('created_at',date('Y'))->whereMonth('created_at',date('m'))->get()->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0);

        }elseif(auth()->user()->type=='DELEGATION'){

            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases()->where('year_id',$this->year->id)->whereYear('created_at',date('Y'))->whereMonth('created_at',date('m'))->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);

        }else{
            
            return auth()->user()->agribusiness->users->reduce(function ($total, $users) {
                return $total + $users->purchases()->where('year_id',$this->year->id)->whereYear('created_at',date('Y'))->whereMonth('created_at',date('m'))->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
                }, 0);
            }, 0);
        }
    }


    private function total_purchase_day_weight()
    {
    
        if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()){

            return $this->year->purchases()->whereDate('created_at',date('Y-m-d'))->get()->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0);

        }elseif(auth()->user()->type=='DELEGATION'){

            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases()->where('year_id',$this->year->id)->whereDate('created_at',date('Y-m-d'))->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);

        }else{
            
            return auth()->user()->agribusiness->users->reduce(function ($total, $users) {
                return $total + $users->purchases()->where('year_id',$this->year->id)->whereDate('created_at',date('Y-m-d'))->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
                }, 0);
            }, 0);
        }
    }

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

    private function total_purchase_delegue()
    {

        if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()){

            return $this->year->purchases->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->amount;
                }, 0));
            }, 0);

        }elseif(auth()->user()->type=='DELEGATION'){

            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->amount;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);

        }else{
            
            return auth()->user()->agribusiness->users->reduce(function ($total, $users) {
                return $total + $users->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->amount;
                    }, 0));
                }, 0);
            }, 0);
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
    
    }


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
