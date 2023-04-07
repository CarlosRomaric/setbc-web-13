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

	public $year;

    public function index()
    {
        $this->authorize('MAGASIN LISTE');
        return view('backend.storage.index');
    }
    
    public function show(Storage $storage)
    {
        $this->authorize('MAGASIN LISTE');

    	$this->year = (session()->get('year_id') === 0 || is_null(session()->get('year_id')) ) ? Year::where([['state',1],['speculation_id',Speculation::where('speculation_name','Cacao')->first()->id]])->first() :  Year::find(session()->get('year_id'));

        session()->put('storage_id',$storage->id);
    
        $total = $storage->verifiedPurchases->reduce(function ($total, $verified_purchase) {
            return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {
                    $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);
                    if($Verified_purchase_item->status=='CORRECT' && $year->speculation->speculation_name==$this->year->speculation->speculation_name)
                        return $t + 1;
                }, 0));
        }, 0);

                            
        $weight = $storage->verifiedPurchases->reduce(function ($total, $verified_purchase) {
            return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) {
                    $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);
                    if($Verified_purchase_item->status=='CORRECT' && $year->speculation->speculation_name==$this->year->speculation->speculation_name)
                        return $t + $Verified_purchase_item->purchaseItem->weight;
                }, 0));
        }, 0);

        return view('backend.storage.show',compact('storage','weight','total'));
    }
}
