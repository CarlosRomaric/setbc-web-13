<?php

namespace App\Http\Controllers\Admin;

use App\Models\Year;
use App\Models\Storage;
use App\Models\Purchase;
use App\Models\YearStat;
use App\Models\Chargement;
use App\Models\Depotvente;
use App\Models\PurchaseSms;
use App\Models\Speculation;
use App\Models\Agribusiness;
use Illuminate\Http\Request;
use App\Models\ChargementItem;
use App\Models\PaiementFailed;
use App\Actions\GetSelectedYear;
use Illuminate\Contracts\View\View;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Auth\Access\AuthorizationException;
//use Panelys\Sms\Sms;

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

    	$this->year = (new GetSelectedYear())->run();
        $this->year_id = $this->year->id;
       
        return view('backend.dashboard.index', [
            'data' => $this->formatData()
        ]);
    }

    public function formatData()
    {
        return [
            'total_purchase_weight_sale_deposit'=> $this->total_purchase_weight_sale_deposit()/1000,
            'total_purchase_weight'=> $this->total_purchase_weight()/1000,
            //'total_purchase_sms'=> $this->total_purchase_sms(),
            'total_stock_storage'=> $this->total_stock_storage()/1000,
            'year'=> $this->year(),
            'year_name'=> $this->year_name(),
            'total_purchase' => $this->total_purchase(),
            'total_purchase_delegue'=> $this->total_purchase_delegue(),
        	'no_sync' => $this->no_sync_purcharse() / 1000,
        	'paiement_failed_total_amount' => $this->paiementFailedTotalAmount(),
        	'solde_delegue' => auth()->user()->type != 'CONSEIL' ? $this->soldeDelegue() : 0,
        	'agribusiness_solde' => auth()->user()->type != 'CONSEIL' ?  $this->agribusinessSolde(): 0,
        	'achat_attendue' => round($this->achat_attendue(), 2),
        	'speculations' => Speculation::all(),
        	'total_purchase_day_weight' => $this->total_purchase_day_weight() / 1000,
			'total_purchase_month_weight' => $this->total_purchase_month_weight() / 1000,
            'quantite_stock'=> $this->total_quantity_store(),
            'total_deposit_sale_amount'=> $this->total_deposit_sale_amount(),
            'total_purchase_delegue_carte'=> $this->total_purchase_delegue_carte(),
            'total_purchase_delegue_espece'=> $this->total_purchase_delegue_espece(),
            'number_bags'=>$this->number_bags(),
            'total_paiement_failed_weight'=>$this->total_paiement_failed_weight()/1000,
            'actual_stock'=>$this->actual_stock()/1000,
            //'balance_sms'=>$this->balance_sms()

        ];
    }

    private function total_purchase_weight_sale_deposit(){
        if(isset(auth()->user()->agribusiness->id)){
            $depotventes = Depotvente::where('agribusiness_id','=',auth()->user()->agribusiness->id)
                                        ->with('purchase')
                                        ->whereHas('purchase', function($query){
                                        $query->where('year_id','=',$this->year_id);
                                    })->get();
            return  $depotventes->reduce(function($total, $depotventesItem){
                return $total + $depotventesItem->purchase->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->weight;
                }, 0);
            }, 0);
        }else{
            $depotventes = Depotvente::orderBy('created_at','DESC')
                ->with('purchase')
                ->whereHas('purchase', function($query){
                 $query->where('year_id','=',$this->year_id);
            })->get();
            
            return $depotventes->reduce(function($total, $depotventesItem){
                return $total + $depotventesItem->purchase->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0);
            }, 0);
        }
       
    }

    private function total_purchase_weight_excluding_sale_deposit(){

        return ($this->total_purchase_weight() - $this->total_purchase_weight_sale_deposit());
    }

    private function total_deposit_sale_amount(){
        if(isset(auth()->user()->agribusiness->id)){
            $depotventes = Depotvente::where('agribusiness_id','=',auth()->user()->agribusiness->id)
                                    //  ->with('purchase')
                                    //  ->whereHas('purchase', function($query){
                                    //     $query->where('year_id','=',$this->year_id);
                                    // })
                                    ->get();
                                    //dump($depotventes);
        
            return format_amount($depotventes->reduce(function($total, $depotventesItem){
                return $total + $depotventesItem->purchase->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0);
            }, 0));
        }else{
            $depotventes =Depotvente::orderBy('created_at','DESC')
            ->with('purchase')
            ->whereHas('purchase', function($query){
                $query->where('year_id','=',$this->year_id);
            })->get();
        
            return format_amount($depotventes->reduce(function($total, $depotventesItem){
                return $total + $depotventesItem->purchase->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0);
            }, 0));
        }
        
    }

    private function total_quantity_store()
    {
        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            $storages = Storage::all();
            return $storages->reduce(function($total,$storage){
                if($this->year->speculation->speculation_name == 'Cacao' )
                {
                    return $total + $storage->CacaoStock/1000;
                }else{
                    return $total + $storage->CafeStock/1000;
                }
            });

        } elseif(auth()->user()->type == 'DELEGATION') {
            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->storages->reduce(function ($total, $storage) {
                    if($this->year->speculation->speculation_name == 'Cacao' )
                    {
                        return $total + $storage->CacaoStock/1000;
                    }else{
                        return $total + $storage->CafeStock/1000;
                    }
                }, 0);
            }, 0);
            return 0;

        } else {

            return auth()->user()->agribusiness->storages->reduce(function ($total, $storage) {
                if($this->year->speculation->speculation_name == 'Cacao' )
                {
                    return $total + $storage->CacaoStock/1000;
                }else{
                    return $total + $storage->CafeStock/1000;
                }
            }, 0);
        }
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

   	 	return $attendue == 0 ? 0 : ($achat / $attendue) * 100;
    }

    public function year_name()
    {
    	$data = Year::where('state','=', 1)->get();
        return $data->count() > 0 ? $data[0]->name :  '';
    }

    public function year()
    {
    	$data = Year::where('state','=', 1)->get();
        return $data->count() > 0 ? date('Y', strtotime($data[0]->year)) :  '';
    }

    public function total_purchase()
    {
        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {

            return $this->year->purchases->count();

        } elseif(auth()->user()->type == 'DELEGATION') {
            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases->reduce(function ($total, $purchase) {
                        return $total + ($purchase->year_id == $this->year->id ? 1 : 0);
                    }, 0);
                }, 0);
            }, 0);

        } else {

            return auth()->user()->agribusiness->users->reduce(function ($total, $users) {
                return $total + $users->purchases->reduce(function ($total, $purchase) {
                    return $total + ($purchase->year_id == $this->year->id ? 1 : 0);
                }, 0);
            }, 0);
        }

    }

    private function number_bags()
    {
        // if(auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdg() || auth()->user()->isAgribusinessAdminSupervieur()){
        //     $total_bags = Purchase::where('year_id','=',$this->year_id)
        //                     ->with('user')
        //                     ->whereHas('user', function ($query){
        //                     $query->where('agribusiness_id','=',auth()->user()->agribusiness->id);
        //                 })->get();
        //     return $total_bags->reduce(function($total, $purchase){
        //         return $total + $purchase->purchaseItems->count();
        //     });
        // }else{
        //     return $this->year->purchases->reduce(function($total, $purchase){
        //         return $total + $purchase->purchaseItems->count();
        //     });
        // }

        if (auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdg() || auth()->user()->isAgribusinessAdminSupervieur()) {
            $total_bags = 
            //Purchase::where('year_id', $this->year_id)
            Purchase::with('user','year')
                ->whereHas('user', function ($query) {
                    $query->where('agribusiness_id', auth()->user()->agribusiness->id);
                })
                ->whereHas('year', function ($query) {
                    
                    $speculationId = (session()->get('speculation_id') === null) ? Speculation::first()->id :session()->get('speculation_id');
                    $query->where('speculation_id',$speculationId);
                })
                ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
                ->select('purchase_items.code')
                ->distinct()
                ->get();
           
            
            $total_chargements = Chargement::with('user','chargementItems', 'year')
                                                ->where('status','Terminé')
                                                ->whereHas('year', function ($query) {
                                                    $speculationId = (session()->get('speculation_id') === null) ? Speculation::first()->id :session()->get('speculation_id');
                                                    $query->where('speculation_id', $speculationId);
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

            return $total_bags->count() - $total_bags_chargements;
            
        } else {
            $total_bags = Purchase::where('year_id', $this->year_id,)
                ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
                ->select('purchase_items.code')
                ->distinct()
                ->get();
            
            return $total_bags->count();
        }
       
    }

    private function total_purchase_weight($without_year=null)
    {
        $query = function ($query) use ($without_year) {
            if ($without_year) {
                $query->where('year_id', $this->year->id);
            }
            return $query->get();
        };

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
           
            $total_purchases_weight = $this->year->purchases->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0);
            
            return  $total_purchases_weight;
        } elseif(auth()->user()->type == 'DELEGATION') {
            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);

        } else {
            return auth()->user()->agribusiness->users->reduce(function ($total, $users) use ($query) {
                return $total + $query($users->purchases())->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
                }, 0);
            }, 0);
        }
    }



    public function calculateTotalnumberBags(Request $request)
    {
        $this->year = (new GetSelectedYear())->run();
        $this->year_id = $this->year->id;
        $total_bags = Purchase::where('year_id', $this->year_id,)
        ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
        ->select('purchase_items.code')
        ->distinct()
        ->get();
    

        return response()->json(['result' =>  $total_bags->count()]);
    }

    public function calculateTotalPurchaseWeight(Request $request)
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
            

        } 
        if(auth()->user()->type == 'DELEGATION') {
            $total_purchases_weight = auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);

        }
        //dd($total_purchases_weight);
        return response()->json(['result' => $total_purchases_weight/1000]);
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
        //dd($total_purchases);
        return response()->json(['result' => $total_purchases]);
    }

    public function calculateTotalPurchaseWeightDay(){

        $this->year = (new GetSelectedYear())->run();
        
        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {

            return $this->year->purchases()->whereDate('created_at',date('Y-m-d'))->get()->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0);

        } elseif(auth()->user()->type == 'DELEGATION') {

            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases()->where('year_id',$this->year->id)->whereDate('created_at',date('Y-m-d'))->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);

        } else {

            return auth()->user()->agribusiness->users->reduce(function ($total, $users) {
                return $total + $users->purchases()->where('year_id',$this->year->id)->whereDate('created_at',date('Y-m-d'))->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
                }, 0);
            }, 0);
        }
    }

   

    public function actual_stock(){

        return $this->total_purchase_weight()-$this->total_stock_loading();
    }

    private function total_purchase_month_weight()
    {
        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            return $this->year->purchases()->whereYear('created_at',date('Y'))->whereMonth('created_at',date('m'))->get()->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0);
        } elseif(auth()->user()->type == 'DELEGATION') {

            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases()->where('year_id',$this->year->id)->whereYear('created_at',date('Y'))->whereMonth('created_at',date('m'))->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);

        } else {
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
        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {

            return $this->year->purchases()->whereDate('created_at',date('Y-m-d'))->get()->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0);

        } elseif(auth()->user()->type == 'DELEGATION') {

            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases()->where('year_id',$this->year->id)->whereDate('created_at',date('Y-m-d'))->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);

        } else {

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

                if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {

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

                if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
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

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {

            return $this->year->purchases->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->amount;
                }, 0));
            }, 0);

        } elseif(auth()->user()->type == 'DELEGATION') {

            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->amount;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);
            
        } else {

            return auth()->user()->agribusiness->users->reduce(function ($total, $users) {
                return $total + $users->purchases()->where('year_id',$this->year->id)->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->amount;
                    }, 0));
                }, 0);
            }, 0);

            // return auth()->user()->agribusiness->users->reduce(function ($total, $users) {
            //     return $total + $users->purchases()->get()->reduce(function ($total, $purchase) {
            //         return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
            //             return $t + $item->amount;
            //         }, 0));
            //     }, 0);
            // }, 0);
        }
    }

    private function total_purchase_delegue_carte(){
        //if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()){
            //dd(auth()->user()->type);
            if(auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur()){
                $purchaseCarte = Purchase::where('year_id','=',$this->year_id)
                                         ->with('user')
                                         ->whereHas('user', function ($query){
                                            $query->where('agribusiness_id','=',auth()->user()->agribusiness->id);
                                        })->get();
                
                // $purchaseCarte = Purchase::with('user')
                //     ->whereHas('user', function ($query){
                //         $query->where('agribusiness_id','=',auth()->user()->agribusiness->id);
                // })->get();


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

    private function total_purchase_delegue_espece(){
        return $this->total_purchase_delegue()-$this->total_purchase_delegue_carte();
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

    public function total_paiement_failed_weight(){
      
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
        return $purchasesFailed->reduce(function($total, $purchase){
          
                 return $total + $purchase->purchaseItems->reduce( function( $t , $purchaseItems){
                        return $t + $purchaseItems->weight;
             });

        });
     
    }

    public function total_stock_loading(){
        $agribusinessId = auth()->user()->agribusiness_id;
        $chargemments= Chargement::with('user')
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

	private function no_sync_purcharse()
    {
    	if (is_null(session()->get('year_id'))) {

                if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {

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

                if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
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
        //dd($year);
   		session()->put('speculation_id',$request->speculation_id);

    	if (!is_null($year)) {
	        session()->put('year_id',$year->id);
	        session()->put('year_purchase_id',$year->id);
        } else {
	        session()->put('year_id',0);
	        session()->put('year_purchase_id',0);
        }

    	return redirect()->back();
    }

    // public function balance_sms(){
    //     $sms = new Sms();
    //     $balance_sms = json_decode($sms->balance());
    //     return $balance_sms->balance;
    // }

    private function total_stock_storage()
    {
        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            // pas necessaire eux il voient rien de tous sa
            return 0;
        } elseif(auth()->user()->type == 'DELEGATION') {

            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) {

                    return $total + $agribusiness->storages->reduce(function ($total, $storage){

                        return $total + $storage->verifiedPurchases->reduce(function ($total, $verified_purchase) {

                            return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {

                                $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);

                                if($Verified_purchase_item->status=='CORRECT' && $year->id==$this->year->id)
                                    return $t + $Verified_purchase_item->purchaseItem->weight;
                                }
                                
                            ,0));

                        }, 0);
                
                },0);

            }, 0);

        } else {

            return auth()->user()->agribusiness->storages->reduce(function ($total, $storage){
                
                return $total + $storage->verifiedPurchases->reduce(function ($total, $verified_purchase) {

                        return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {

                                $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);
                                if(!is_null($year))
                                {
                                    if($Verified_purchase_item->status=='CORRECT' && $year->id==$this->year->id)
                                        return $t + $Verified_purchase_item->purchaseItem->weight;
                                }
                            

                            }
                            
                        ,0));

                    }, 0);
            
            },0);
        }
    }

}