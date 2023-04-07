<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use App\Models\Year;
use App\Models\YearStat;
use DB;

class YearController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
        $this->authorize('CAMPAGNE LISTE');

        return view('backend.year.index');
    }

    
    public function enable(Year $year)
    {
        $this->authorize('ACTIVE CAMPAGNE');
    
		$year_close = Year::where([['state','=',1],['speculation_id','=',$year->speculation_id]])->get()->first();

        if(isset($year_close->id)){
            $year_stat = new YearStat;
            $year_stat->year_id = $year_close->id;
            $year_stat->total_weight_purchase = $this->total_purchase_weight();
            $year_stat->total_purchase = $this->total_purchase();
            $year_stat->percent = $this->achat_attendue();
            $year_stat->save();

            // DB::table('years')
            // ->update(['state'=>3]);
                                    
            $year_close->state = 3;
            $year_close->update();
        }
    
        $year->state = 1;
        $year->update();
    
        return back();
    }

 	public function total_purchase(){
        return DB::select("SELECT COUNT(purchases.id) as total_purchase FROM purchases,years WHERE purchases.year_id= years.id AND years.state=1 ")[0]->total_purchase+0;
    }

 	private function total_purchase_weight()
    {
         return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,years WHERE  purchases.year_id= years.id AND years.state=1 AND purchase_items.purchase_id=purchases.id ")[0]->total_weight+0;
    }

	private function achat_attendue(){
    	
        $attendue = 0;
        $achat = 0;
    	$year = Year::where('state','=',1)->get()->first();

        if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()):
            foreach($year->QuotaFarmers()->get() as $quota_farmer){
              $attendue += $quota_farmer->quota;
            }
         else:
    
    		if(!is_null(auth()->user()->agribusiness)){   
    
	             foreach(auth()->user()->agribusiness->Farmers()->get() as $farmer){
                	$attendue += $farmer->QuotaFarmers->where('year_id',$year->id)->first()->quota ?? 0;
             	}
             }
    
         endif;
    
         $achat =  DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases WHERE purchase_items.purchase_id=purchases.id AND year_id='$year->id' ")[0]->total_weight+0;
      
	
   	 	return $attendue==0 ? 0 : ($achat/$attendue)*100;
    
    }



}
