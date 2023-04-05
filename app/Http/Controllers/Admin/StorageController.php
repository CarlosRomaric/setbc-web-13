<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use App\Models\Storage;
use App\Models\Year;
use App\Models\Speculation;
use DB;

class StorageController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
        $this->authorize('MAGASIN LISTE');

        return view('backend.storage.index');
    }
    
    public function show(Storage $storage)
    {
        $this->authorize('MAGASIN LISTE');

        session()->put('storage_id',$storage->id);
     	$query = '';
    
    	if(!is_null(session()->get('year_id'))){
    		// $query = " year_id='".session()->get('year_id')."' AND";
        	$year = Year::find(session()->get('year_id'));
        	$speculation = Speculation::find($year->speculation_id);
        	$query = "years.speculation_id=speculations.id AND years.id=purchases.year_id AND speculations.speculation_name='$speculation->speculation_name' AND";
    	}
    

        $weight = DB::select("SELECT SUM(`weight`) as `weight`
                    FROM purchase_items,purchases,verified_purchases,verified_purchase_items,years,speculations
                    WHERE $query purchase_items.purchase_id=purchases.id AND verified_purchases.purchase_id=purchases.id AND verified_purchase_items.status='CORRECT' AND verified_purchase_items.purchase_item_id=purchase_items.id
                    AND storage_id='$storage->id'")[0]->weight+0;
        $total = DB::select("SELECT count(purchase_items.id) as `total`
                    FROM purchase_items,purchases,verified_purchases,verified_purchase_items,years,speculations
                    WHERE $query purchase_items.purchase_id=purchases.id AND verified_purchases.purchase_id=purchases.id AND verified_purchase_items.status='CORRECT' AND verified_purchase_items.purchase_item_id=purchase_items.id
                    AND storage_id='$storage->id'")[0]->total+0;

        return view('backend.storage.show',compact('storage','weight','total'));
    }
}
