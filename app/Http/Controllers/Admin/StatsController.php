<?php

namespace App\Http\Controllers\Admin;

use App\Models\Year;
use App\Models\Purchase;
use App\Models\Chargement;
use App\Models\Depotvente;
use App\Models\Speculation;
use App\Models\Agribusiness;
use Illuminate\Http\Request;
use App\Models\PaiementFailed;
use App\Actions\GetSelectedYear;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;


class StatsController extends Controller
{
    public $year;
	public $year_id;
    public $total_purchases_weight;
    
    public function __construct()
    {
    	$this->year = (new GetSelectedYear())->run();
        $this->year_id = $this->year->id;
       
    }
  
    public function calculateTotalnumberBags(Request $request)
    {
        $this->year = (new GetSelectedYear())->run();
        $this->year_id = $this->year->id;


        if (auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdg() || auth()->user()->isAgribusinessAdminSupervieur()) {
            $total_bags = 
            //Purchase::where('year_id', $this->year_id)
            Purchase::with('user','year')
                ->whereHas('user', function ($query) {
                    $query->where('agribusiness_id', auth()->user()->agribusiness->id);
                })
                ->whereHas('year', function ($query) {
                    if(session()->get('speculation_id')!='tout')
                    {
                        $speculationId = (session()->get('speculation_id') === null) ? Speculation::first()->id :session()->get('speculation_id');
                        $query->where('speculation_id',$speculationId);
                    }
                    
                })
                ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
                ->select('purchase_items.code')
                ->distinct()
                ->get();
           
            
            $total_chargements = Chargement::with('user','chargementItems', 'year')
                                                ->where('status','Terminé')
                                                ->whereHas('year', function ($query) {
                                                    if(session()->get('speculation_id')!='tout'){
                                                        $speculationId = (session()->get('speculation_id') === null) ? Speculation::first()->id :session()->get('speculation_id');
                                                        $query->where('speculation_id', $speculationId);
                                                    }
                                                })
                                                ->whereHas('user', function($query){
                                                    $query->where('agribusiness_id','=',auth()->user()->agribusiness_id);
                                                })->get();

            $total_bags_chargements = $total_chargements->reduce(function($total, $chargement){
                return $total + $chargement->chargementItems->count();
            });
            //$speculation = 
            //dump($total_bags, $total_chargements, session()->get('speculation_id'), Speculation::first()->speculation_name);
            //dd($total_bags_chargements);

            $result = $total_bags->count() - $total_bags_chargements;
            return response()->json(['result' =>  $result]);
        } else {

        $total_bags = Purchase::where('year_id', $this->year_id,)
        ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
        ->select('purchase_items.code')
        ->distinct()
        ->get();

        }

        return response()->json(['result' =>  $total_bags->count()]);
    }

    

    public function calculateTotalPurchaseWeight()
    {
        $this->year = (new GetSelectedYear())->run();
       
      
        // $result = $this->total_purchase_weight($this->year);
        $total_purchases_weight='';
        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
           
            $total_purchases_weight = $this->year->purchases->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0);
            $this->total_purchases_weight = $total_purchases_weight;

        }elseif(auth()->user()->type == 'DELEGATION') {
            $total_purchases_weight = auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);
            $this->total_purchases_weight = $total_purchases_weight;

        }else{
            $result = DB::select("select sum(weight) as TotalWeight from purchase_items where purchase_id in (select id from purchases where user_id in (select id from users where agribusiness_id='".auth()->user()->agribusiness->id."' and type='delegue') and year_id in (select id from years where speculation_id='".$this->year->speculation->id."'));");
            $total_purchases_weight = ($result[0]->TotalWeight); 
            $this->total_purchases_weight = $total_purchases_weight;
        }
        
        //$this->total_purchases_weight = $total_purchases_weight;
        
        
        return response()->json(['result' => number_format($total_purchases_weight/1000, 3)]);
    }

    public function calculateTotalPurchase()
    {
        $this->year = (new GetSelectedYear())->run();
       
        $total_purchases = 0;
        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {

            $total_purchases = $this->year->purchases->count();

        } elseif(auth()->user()->type == 'DELEGATION') {
            $total_purchases = auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases->reduce(function ($total, $purchase) {
                        return $total + ($purchase->year_id == $this->year->id ? 1 : 0);
                    }, 0);
                }, 0);
            }, 0);

        } else {

            $total_purchases = auth()->user()->agribusiness->users->reduce(function ($total, $users) {
                return $total + $users->purchases->reduce(function ($total, $purchase) {
                    return $total + ($purchase->year_id == $this->year->id ? 1 : 0);
                }, 0);
            }, 0);
        }
        
       
        return response()->json(['result' => $total_purchases]);
    }

    public function calculateTotalPurchaseWeightDay(){

        $this->year = (new GetSelectedYear())->run();
        $total_purchases_weight_day= 0;
        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {

            $total_purchases_weight_day =  $this->year->purchases()->whereDate('created_at',date('Y-m-d'))->get()->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0);

        } elseif(auth()->user()->type == 'DELEGATION') {

            $total_purchases_weight_day = auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases()->where('year_id',$this->year->id)->whereDate('created_at',date('Y-m-d'))->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);

        } else {

            $total_purchases_weight_day = auth()->user()->agribusiness->users->reduce(function ($total, $users) {
                return $total + $users->purchases()->where('year_id',$this->year->id)->whereDate('created_at',date('Y-m-d'))->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
                }, 0);
            }, 0);
        }
        //dd($total_purchases_weight_day);
        return response()->json(['result' => (int) $total_purchases_weight_day/1000]);
       
    }

    public function calculateTotalPurchaseWeightMonth(){

        $this->year = (new GetSelectedYear())->run();

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            $total_purchases_weight_month = $this->year->purchases()->whereYear('created_at',date('Y'))->whereMonth('created_at',date('m'))->get()->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0)/1000;
        } elseif(auth()->user()->type == 'DELEGATION') {

            $total_purchases_weight_month = auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases()->where('year_id',$this->year->id)->whereYear('created_at',date('Y'))->whereMonth('created_at',date('m'))->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0)/1000;

        } else {
            $total_purchases_weight_month = auth()->user()->agribusiness->users->reduce(function ($total, $users) {
                return $total + $users->purchases()->where('year_id',$this->year->id)->whereYear('created_at',date('Y'))->whereMonth('created_at',date('m'))->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
                }, 0);
            }, 0)/1000;
        }

        return response()->json(['result' => $total_purchases_weight_month]);
    }


    private function achat_attendue()
    {
        $attendue = 0;
        $achat = 0;

    	if(session()->get('year_id') === 0)
        	$year = new Year;

    	if(is_null(session()->get('year_id')))
        	$year = Year::where('state','=',1)->get()->first();

    	if(!is_null(session()->get('year_id')))
        	$year = $this->year;


        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()):
            foreach($year->quotaFarmers()->get() as $quota_farmer) {
              $attendue += $quota_farmer->quota;
            }
    	 elseif(auth()->user()->type == "DELEGATION"):

    		foreach(Agribusiness::where('delegation_id','=',auth()->user()->delegation_id)->get() as $agribusiness){

	             foreach($agribusiness->farmers()->get() as $farmer){
                	$attendue += $farmer->QuotaFarmers->where('year_id', $year->id)->first()->quota ?? 0;
             	}
             }
         else:

    		if(!is_null(auth()->user()->agribusiness)){

	             foreach(auth()->user()->agribusiness->farmers()->get() as $farmer){
                	$attendue += $farmer->QuotaFarmers->where('year_id', $year->id)->first()->quota ?? 0;
             	}
             }

         endif;

    	if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {

            $achat = $year->purchases->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
            }, 0);

      	}
    	elseif (auth()->user()->type == "DELEGATION") {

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

            $attendue == 0 ? 0 : ($achat / $attendue) * 100;
            $achat_attendue = $attendue;
            return response()->json(['result' => $achat_attendue]);
    }

    public function calculateTotalPurchaseWeightAgribusiness($without_year=null)
    {
        $this->year = (new GetSelectedYear())->run();
        $query = function ($query) use ($without_year) {
        if ($without_year) {
            $query->where('year_id', $this->year->id);
        }
            return $query->get();
        };
        $total_purchases_weight = 0;
        if (auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
        
            $total_purchases_weight = $this->year->purchases->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0);
            
        //return  $total_purchases_weight;
        } elseif(auth()->user()->type == 'DELEGATION') {
            $total_purchases_weight = auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);

        } else {
            //dd($this->year->speculation->id);
            $result = DB::select("select sum(weight) as TotalWeight from purchase_items where purchase_id in (select id from purchases where user_id in (select id from users where agribusiness_id='".auth()->user()->agribusiness->id."' and type='delegue') and year_id in (select id from years where speculation_id='".$this->year->speculation->id."'));");
            $total_purchases_weight = number_format(($result[0]->TotalWeight)/1000, 3);
        }
        return response()->json(['result' => $total_purchases_weight]);
      
    }

    public function total_stock_loading(){

        $agribusinessId = auth()->user()->agribusiness_id;
        $chargemments= Chargement::with('user')
                                 ->where('speculation_id','=',$this->year->speculation_id)
                                 ->whereHas('user',function($query) use ($agribusinessId){
                                    $query->where('agribusiness_id','=',$agribusinessId);
                                 })
                                 ->get();
         

        $value= $chargemments->reduce(function($total, $chargement){
            return $total + $chargement->chargementItems->reduce(function($t,$chargementItem){
                return $t + $chargementItem->weight;
            });
        });


	return ceil($value);

    }

    public function calculateActualStock(){
        $this->calculateTotalPurchaseWeight();
        
        $actual_stock = ($this->total_purchases_weight - $this->total_stock_loading())/1000;
        //dd($actual_stock);
        return response()->json(['result' => number_format($actual_stock, 3)]);

    }



    public function calculateTotalPaiementFailedWeight(){
      
        $paiementFailed = PaiementFailed::all();
        //dump($paiementFailed);
        $referencePaiementFailed = [];
        $referencePaiementFailed = array_reduce($paiementFailed->toArray(), function($reference, $item){
            $reference[]= $item['reference'];
            return $reference;
        }, $referencePaiementFailed);

        $purchasesFailed = Purchase::where('year_id','=',$this->year_id)
                            ->with('user')
                            ->whereHas('user', function($query){
                                $query->where('agribusiness_id','=',auth()->user()->agribusiness_id);
                            })
                            ->whereIn('reference', $referencePaiementFailed)
                            ->get();
        //dump($purchasesFailed);
        //$weightPurchaseFailed = 0;
        // foreach ($purchasesFailed as $purchases) {
        //    foreach ($purchases->purchaseItems as  $purchaseItems) {
        //         $weightPurchaseFailed += $purchaseItems->weight;
        //    }
        // }
        // dump($weightPurchaseFailed);
        $paiementFailedWeight = $purchasesFailed->reduce(function($total, $purchase){
          
                 return $total + $purchase->purchaseItems->reduce( function( $t , $purchaseItems){
                        return $t + $purchaseItems->weight;
             });

        });

        return  response()->json(['result' => number_format($paiementFailedWeight/1000, 3)]);
        
    }

    public function paiementFailedTotalAmount()
    {
    	if (auth()->user()->isAdmin()) {
    		$amountPaiementFailed = PaiementFailed::query()
 		   	->where('status','=','IMPAYE')
            ->sum('amount');
    	} else {
    		$amountPaiementFailed= PaiementFailed::query()
	    	->where('status','=','IMPAYE')
    		->whereHas('user', function($query) {
    			$query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
    		})
    		->sum('amount');
    	}

        //return $amountPaiementFailed;
        return  response()->json(['result' => format_amount($amountPaiementFailed)]);
    }


    public function calaulateTotalDepositSaleAmount(){
        if(isset(auth()->user()->agribusiness->id)){
           
            $depotventes = Depotvente::where('agribusiness_id','=',auth()->user()->agribusiness->id)
                                     ->where('status','=',0)
                                    //  ->with('purchase')
                                    //  ->whereHas('purchase', function($query){
                                    //     $query->where('year_id','=',$this->year_id);
                                    // })
                                     ->get();
                                    //dump($depotventes);
        
            $totalAmountDepotVente = format_amount($depotventes->reduce(function($total, $depotventesItem){
                return $total + $depotventesItem->purchase->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0);
            }, 0));
            //dd($totalAmountDepotVente);
        }else{
            $depotventes =Depotvente::orderBy('created_at','DESC')
            ->where('status','=',0)
            ->with('purchase')
            ->whereHas('purchase', function($query){
                $query->where('year_id','=',$this->year_id);
            })->get();
        
            $totalAmountDepotVente = format_amount($depotventes->reduce(function($total, $depotventesItem){
                return $total + $depotventesItem->purchase->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0);
            }, 0));
        }

        return  response()->json(['result' => $totalAmountDepotVente]);
    }


    public function calculateTotalPurchaseWeightSaleDeposit(){
        if(isset(auth()->user()->agribusiness->id)){
            $depotventes = Depotvente::where('agribusiness_id','=',auth()->user()->agribusiness->id)
                                        ->where('status','=',0)
                                        ->with('purchase')
                                        ->whereHas('purchase', function($query){
                                        $query->where('year_id','=',$this->year_id);
                                    })->get();

            $totalStockDepotVente =  $depotventes->reduce(function($total, $depotventesItem){
                return $total + $depotventesItem->purchase->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->weight;
                }, 0);
            }, 0);
            
        }else{
            $depotventes = Depotvente::orderBy('created_at','DESC')
                ->with('purchase')
                ->where('status','=',0)
                ->whereHas('purchase', function($query){
                 $query->where('year_id','=',$this->year_id);
            })->get();
            
            $totalStockDepotVente = $depotventes->reduce(function($total, $depotventesItem){
                return $total + $depotventesItem->purchase->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0);
            }, 0);
        }

        return  response()->json(['result' => $totalStockDepotVente/1000]);
       
    }



    public function calculateTotalPurchaseDelegateCard(){
        
            if(auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur()){
                $purchaseCarte = Purchase::where('year_id','=',$this->year_id)
                                         ->with('user')
                                         ->whereHas('user', function ($query){
                                            $query->where('agribusiness_id','=',auth()->user()->agribusiness->id);
                                        })->get();
                


                $amountPaidOnCard = $purchaseCarte->reduce(function ($total, $purchase){
                    return $total + $purchase->amount_push;
                });
            }else{
                $purchaseCarte = Purchase::where('year_id','=',$this->year_id)
                                        ->get();

                $amountPaidOnCard = $purchaseCarte->reduce(function ($total, $purchase){
                    return $total + $purchase->amount_push;
                });
            }   
           
            return  response()->json(['result' => format_amount($amountPaidOnCard)]);
    }

    private function total_purchase_delegue()
    {

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {

            $totalPurchaseDelegate = $this->year->purchases->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->amount;
                }, 0));
            }, 0);

        } elseif(auth()->user()->type == 'DELEGATION') {

            $totalPurchaseDelegate = auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->amount;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);
            
        } else {

            $totalPurchaseDelegate= auth()->user()->agribusiness->users->reduce(function ($total, $users) {
                return $total + $users->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->amount;
                    }, 0));
                }, 0);
            }, 0);

           
        }
        return $totalPurchaseDelegate;
        //return  response()->json(['result' => format_amount($totalPurchaseDelegate)]);
    }

    public function total_purchase_delegue_carte(){
           
            if(auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur()){
                $purchaseCarte = Purchase::where('year_id','=',$this->year_id)
                                         ->with('user')
                                         ->whereHas('user', function ($query){
                                            $query->where('agribusiness_id','=',auth()->user()->agribusiness->id);
                                        })->get();

                return $purchaseCarte->reduce(function ($total, $purchase){
                    return $total + $purchase->amount_push;
                });
            }else{
                $purchaseCarte = Purchase::where('year_id','=',$this->year_id)
                                        ->get();

                return $purchaseCarte->reduce(function ($total, $purchase){
                    return $total + $purchase->amount_push;
                });
            }   
           
        //}
    }

    


    public function calculateAmountPaidInCash(){
        $totalAmountCash =  Purchase::where('year_id','=',$this->year_id)
            ->with('user')
            ->whereHas('user', function ($query){
            $query->where('agribusiness_id','=',auth()->user()->agribusiness->id);
        })->get();

        $amountPaidInCash = $totalAmountCash->reduce(function($total, $purchase){
            return $total + $purchase->cash_amount;
        });

        //$amountPaidInCash = $this->total_purchase_delegue()-$this->total_purchase_delegue_carte();
        
        return  response()->json(['result' => format_amount($amountPaidInCash)]);
    }


}
