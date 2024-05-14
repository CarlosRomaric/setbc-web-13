<?php

namespace App\Http\Controllers\Admin;

use App\Models\Year;
use App\Models\Purchase;
use App\Models\Agribusiness;
use Illuminate\Http\Request;
use App\Actions\GetSelectedYear;
use App\Http\Controllers\Controller;

class StatsController extends Controller
{
    public $year;
	public $year_id;
    
    public function __invoke()
    {
        $this->authorize('TABLEAU DE BORD');

    	$this->year = (new GetSelectedYear())->run();
        $this->year_id = $this->year->id;
       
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
        return response()->json(['result' => (int) $total_purchases_weight/1000]);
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

}
