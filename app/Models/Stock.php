<?php


namespace App\Models;
use DB;

class Stock
{

    public static function agribusinessVerifiedStock($agribusinessId)
    {
        $storages = Storage::where('agribusiness_id', '=', $agribusinessId)->pluck('id')->toArray();

        $purchases = VerifiedPurchaseItem::with('purchaseItem')
            ->whereHas('verifiedPurchase', function ($q) use ($storages) {
                $q->whereIn('storage_id', $storages);
            })
            ->where('status', 'CORRECT')
            ->get();

        return $purchases->reduce(function ($total, $item) {
            return $total + $item->purchaseItem->weight;
        }, 0);
    }


    public static function agribusinessVerifiedStockQuery($agribusinessId)
    {
    
    	if(is_null(session()->get('year_id'))){

	        return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,verified_purchase_items,users,years WHERE purchase_items.purchase_id=purchases.id 
                           AND verified_purchase_items.purchase_item_id=purchase_items.id
                           AND verified_purchase_items.status='CORRECT'  AND  purchases.year_id= years.id AND years.state=1
                           AND users.id=purchases.user_id AND users.agribusiness_id = '$agribusinessId' ")[0]->total_weight+0;
        }else{
	        return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,verified_purchase_items,users,years WHERE purchase_items.purchase_id=purchases.id 
                           AND verified_purchase_items.purchase_item_id=purchase_items.id
                           AND verified_purchase_items.status='CORRECT'  AND  purchases.year_id= years.id AND years.id='".session()->get('year_id')."'
                           AND users.id=purchases.user_id AND users.agribusiness_id = '$agribusinessId' ")[0]->total_weight+0;
        }
    }

    public static function agribusinessUnVerifiedStock($agribusinessId)
    {
        $users = User::where('agribusiness_id', '=', $agribusinessId)->pluck('id')->toArray();
        $purchase = PurchaseItem::with('purchase')
            ->whereHas('purchase.user', function ($q) use ($users) {
                return $q->whereIn('id', $users);
            })
            ->get();

        return $purchase->reduce(function ($total, $item) {
                     return $total + $item->weight;
                }, 0);

    }


    public static function buyerVerifiedStock($buyerId)
    {
        $storages = Storage::where('buyer_id', '=', $buyerId)->pluck('id')->toArray();

        $purchases = VerifiedPurchaseItem::with('purchaseItem')
            ->whereHas('verifiedPurchase', function ($q) use ($storages) {
                $q->whereIn('storage_id', $storages);
            })
            ->where('status', 'CORRECT')
            ->get();

        return $purchases->reduce(function ($total, $item) {
            return $total + $item->purchaseItem->weight;
        }, 0);
    }

    public static function buyerUnVerifiedStock($buyerId)
    {
        $users = User::where('buyer_id', '=', $buyerId)->pluck('id')->toArray();
        $purchase = PurchaseItem::with('purchase')
            ->whereHas('purchase.user', function ($q) use ($users) {
                return $q->whereIn('id', $users);
            })
            ->get();

        return $purchase->reduce(function ($total, $item) {
            return $total + $item->weight;
        }, 0);
    }

}
