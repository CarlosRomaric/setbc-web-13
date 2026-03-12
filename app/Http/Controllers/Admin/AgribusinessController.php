<?php

namespace App\Http\Controllers\Admin;

use App\Http\Clients\PushClient;
use Log;
use App\Models\Purchase;
use App\Models\Chargement;
use App\Models\Delegation;
use App\Models\Depotvente;
use App\Models\PurchaseSms;
use App\Models\Year;
use App\Models\Agribusiness;
use App\Models\Speculation;
use App\Models\PaiementFailed;
use App\Actions\GetSelectedYear;
use Illuminate\Contracts\View\View;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Auth\Access\AuthorizationException;

class AgribusinessController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */

    private $agribusiness;
    public $year;
    public $year_id;
    private PushClient $pushClient;

    public function __construct(PushClient $pushClient)
    {
        $this->pushClient = $pushClient;
    }

    public function index(Delegation $delegation = null)
    {
        $this->authorize('COOPERATIVE LISTE');

        // Only set delegation_id if a specific delegation is provided
        if ($delegation) {
            session()->put('delegation_id', $delegation->id);
        } else {
            // For admins accessing the main route, clear the delegation filter to show all
            $user = auth()->user();
            if ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
                session()->forget('delegation_id');
            } else {
                // For non-admin users, default to their own delegation
                session()->put('delegation_id', $user->delegation->id);
                $delegation = $user->delegation;
            }
        }

        return view('backend.agribusiness.index', compact('delegation'));
    }

    public function agribusinesses_sign()
    {
        $this->authorize('DEMANDE COOPERATIVE LISTE');

        return view('backend.agribusiness-sign.index');
    }

    public function show(Agribusiness $agribusiness)
    {
        $this->authorize('COOPERATIVE LISTE');

        $this->agribusiness = $agribusiness;
        $this->year = (new GetSelectedYear)->run();
        $this->year_id = $this->year->id;   

        session()->put('agribusiness_id', $agribusiness->id);

        // Default speculation to Cacao when no product has been selected yet,
        // so the stats match what the dropdown visually shows on first load.
        if (!session()->has('speculation_id')) {
            $cacaoSpeculation = Speculation::where('speculation_name', 'Cacao')->first();
            if ($cacaoSpeculation) {
                session()->put('speculation_id', $cacaoSpeculation->id);
                $cacaoYear = Year::where('speculation_id', $cacaoSpeculation->id)->where('state', 1)->first();
                if ($cacaoYear) {
                    session()->put('year_id', $cacaoYear->id);
                    session()->put('year_purchase_id', $cacaoYear->id);
                }
            }
        }

        //dd($this->agribusiness->id, session()->get('agribusiness_id'));
        return view('backend.agribusiness.show', [
            'data' => $this->formatData()
        ]);
    }

    public function formatData()
    {
        return [
            "agribusiness"=> $this->agribusiness,
            'total_purchase_weight'=> $this->total_purchase_weight() / 1000,
            'total_purchase_sms'=> $this->total_purchase_sms(),
            'year'=> $this->year(),
            'total_purchase' => $this->total_purchase(),
            'total_purchase_delegue'=> $this->total_purchase_delegue(),
            'year_name'=> $this->year_name(),
        	'no_sync'=>$this->no_sync_purchase() / 1000,
            'agribusiness_name'=> $this->agribusiness->name,
        	'paiement_failed_total_amount' => $this->paiementFailedTotalAmount(),
            'agribusiness_solde'=>$this->agribusinessSolde(),
            'solde_delegue'=>$this->soldeDelegue(),
            'number_bags'=>$this->number_bags(),
            'actual_stock'=>$this->actual_stock()/1000,
            'total_purchase_weight_sale_deposit'=>$this->total_purchase_weight_sale_deposit(),
            'total_paiement_failed_weight'=>$this->total_paiement_failed_weight(),
            'total_purchase_delegue_carte'=> $this->total_purchase_delegue_carte(),
            'total_purchase_delegue_espece'=> $this->total_purchase_delegue_espece(),
        ];
    }



    private function soldeDelegue()
    {
        $users = auth()->user();
    	$token = $users->getToken();
    	if ($token == false) {
        	return 0;
        }

    	$object_solde = $this->getSolde();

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


    private function agribusinessSolde()
    {
        $users = auth()->user();
    	$token = $users->getToken();

    	if ($token == false) {
        	return 'Solde indisponible';
        }

        $object_solde = $this->getSolde();

    	if (!is_null($object_solde) && is_array($object_solde->object)) {
        	foreach ($object_solde->object as $data) {
        		if ($data->isManager) {
            		return format_amount($data->balance);
            	}
        	}
        }

    	return 0;
    }


    public function getSolde(): ?object
    {
        $data = [
            "posId" => (string) $this->agribusiness->pos_id,
            "username" => ""
        ];

        return $this->pushClient->getSoldOfVirtualAccount($data);
    }


	public function paiementFailedTotalAmount()
    {
    	if (auth()->user()->isAdmin()) {
            //get the id of the current agriBusiness

            $sumOfImpayeFailedPayments = $this->agribusiness->users->sum(function ($user) {
                return $user->impayePaiementFaileds->sum('amount');
            });

    		return $sumOfImpayeFailedPayments;

    	} else {
    		return PaiementFailed::query()
	    	->where('status','=','IMPAYE')
    		->whereHas('user', function($query) {
    			$query->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
    		})
    		->sum('amount');
    	}
    }

    public function year_name()
    {
        return $this->year->name;
    }

    public function year()
    {
    	return $this->year;

    }

    public function total_purchase()
    {
        return $this->agribusiness->users->reduce(function ($total, $users) {
            return $total + $users->purchases->reduce(function ($total, $purchase) {
                return $total + ($purchase->year_id == $this->year->id ? 1 : 0);
            }, 0);
        }, 0);
    }

    private function total_purchase_weight($without_year=null)
    {
        return $this->agribusiness->users->reduce(function ($total, $users) {
            return $total + $users->purchases()->where('year_id', $this->year->id)->get()->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0);
        }, 0);

        // $query = function ($query) use ($without_year) {
        //     if (!$without_year) {
        //         $query->where('year_id', $this->year->id);
        //     }
        //     return $query->get();
        // };

        // return $this->agribusiness->users->reduce(function ($total, $users) use ($query) {
        //     return $total + $query($users->purchases())->reduce(function ($total, $purchase) {
        //         return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
        //             return $t + $item->weight;
        //         }, 0));
        //     }, 0);
        // }, 0);
    }

    private function total_purchase_delegue()
    {
        return $this->agribusiness->users->reduce(function ($total, $users) {
            return $total + $users->purchases()->where('year_id', $this->year->id)->get()->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->amount;
                }, 0));
            }, 0);
        }, 0);
    }

	private function total_purchase_sms()
    {

        if(in_array(auth()->user()->type, ['CONSEIL', 'DEVELOPER', 'PANELYS','ADMIN']))
        {
            $sum_of_pending_payments = $this->agribusiness->users->sum(function ($user) {
                return $user->pendingPurchases->sum('amount_push');
            });

    		return $sum_of_pending_payments;

        }else{

            return PurchaseSms::query()
            ->where('status', '=', 'EN ATTENTE')
            ->whereHas('year', function($query) {
                $query->when(!is_null(session()->get('year_id')), function($query) {
                    $query->where('id', '=', session()->get('year_id'));
                   }, function($query) {
                     $query->where('state', '=', 1);
                });
            })
             ->when(!in_array(auth()->user()->type, ['CONSEIL', 'DEVELOPER', 'PANELYS','ADMIN']), function ($query) {
                $query->whereHas('user', function($query) {
                    $query->where('agribusiness_id', '=', $this->agribusiness->id);
                });
           })
           ->sum('amount_push');

        }
    }

	private function no_sync_purchase()
    {

        if(in_array(auth()->user()->type, ['CONSEIL', 'DEVELOPER', 'PANELYS','ADMIN']))
        {
            $sum_of_pending_payments = $this->agribusiness->users->sum(function ($user) {
                return $user->pendingPurchases->sum('quantity');
            });

    		return $sum_of_pending_payments;
        }
        else{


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
                   $query->where('agribusiness_id', '=', $this->agribusiness->id);
               });
           })
           ->sum('quantity');


        }
    }

    public function status(Agribusiness $agribusiness)
    {
        $agribusiness->update([
            'status' => !$agribusiness->status
        ]);

        return redirect()->back();
    }

    private function number_bags()
    {

                // $total_bags = Purchase::where('year_id', $this->year->id)
                // ->whereHas('user', function ($query) {
                //     $query->where('agribusiness_id', $this->agribusiness->id);
                // })
                // ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
                // ->select('purchase_items.code')
                // ->distinct()
                // ->get();
                // return $total_bags->count();

            // $total_bags = Purchase::where('year_id','=',$this->year->id)
            //                 ->with('user')
            //                 ->whereHas('user', function ($query){
            //                 $query->where('agribusiness_id','=',$this->agribusiness->id);
            //             })->get();
            // return $total_bags->reduce(function($total, $purchase){
            //     return $total + $purchase->purchaseItems->count();
            // });

            $total_bags = Purchase::where('year_id', $this->year_id,)
            ->whereHas('user', function ($query) {
                    $query->where('agribusiness_id', $this->agribusiness->id);
             })
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->select('purchase_items.code')
            ->distinct()
            ->get();

        return $total_bags->count();



    }

    public function total_stock_loading(){
        $agribusinessId = $this->agribusiness->id;
        // $chargemments= Chargement::with('user')
        //                          ->where('year_id','=',$this->year->id)
        //                          ->whereHas('user',function($query) use ($agribusinessId){
        //                             $query->where('agribusiness_id','=',$agribusinessId);
        //                          })
        //                          ->get();

        // return $chargemments->reduce(function($total, $chargement){
        //     return $total + $chargement->load_quantity;
        // });

        $chargemments= Chargement::with('user')
                ->whereHas('user',function($query) use ($agribusinessId){
                $query->where('agribusiness_id','=',$agribusinessId);
                })
                ->get();


        return $chargemments->reduce(function($total, $chargement){
            return $total + $chargement->chargementItems->reduce(function($t,$chargementItem){
                return $t + $chargementItem->weight;
            });
         });



    }

    public function actual_stock(){
        return $this->total_purchase_weight()-$this->total_stock_loading();
    }

    private function total_purchase_weight_sale_deposit(){
        if(isset($this->agribusiness->id)){
            $depotventes = Depotvente::where('agribusiness_id','=',$this->agribusiness->id)
                                        ->with('purchase')
                                        ->whereHas('purchase', function($query){
                                        $query->where('year_id','=',$this->year->id);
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
                 $query->where('year_id','=',$this->year->id);
            })->get();

            return $depotventes->reduce(function($total, $depotventesItem){
                return $total + $depotventesItem->purchase->purchaseItems->reduce(function ($total, $item) {
                    return $total + $item->amount;
                }, 0);
            }, 0);
        }

    }



    public function total_paiement_failed_weight(){

        $paiementFailed = PaiementFailed::all();

        $referencePaiementFailed = [];
        $referencePaiementFailed = array_reduce($paiementFailed->toArray(), function($reference, $item){
            $reference[]= $item['reference'];
            return $reference;
        }, $referencePaiementFailed);

        $purchasesFailed = Purchase::where('year_id','=',$this->year->id)
                            ->with('user')
                            ->whereHas('user', function($query){
                                $query->where('agribusiness_id','=',$this->agribusiness->id);
                            })
                            ->whereIn('reference', $referencePaiementFailed)
                            ->get();

        return $purchasesFailed->reduce(function($total, $purchase){

                 return $total + $purchase->purchaseItems->reduce( function( $t , $purchaseItems){
                        return $t + $purchaseItems->weight;
             });

        });

    }

    private function total_purchase_delegue_carte(){
        //if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()){
            //dd(auth()->user()->type);

                $purchaseCarte = Purchase::where('year_id','=',$this->year->id)
                                         ->with('user')
                                         ->whereHas('user', function ($query){
                                            $query->where('agribusiness_id','=',$this->agribusiness->id);
                                        })->get();

                return $purchaseCarte->reduce(function ($total, $purchase){
                    return $total + $purchase->amount_push;
                });


        //}
    }


    private function total_purchase_delegue_espece(){
        return $this->total_purchase_delegue()-$this->total_purchase_delegue_carte();
    }

}
