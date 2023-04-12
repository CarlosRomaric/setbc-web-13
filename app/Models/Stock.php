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

        $years = (session()->get('year_id') === 0 || is_null(session()->get('year_id')) ) ? Year::where([['state',1],['speculation_id',Speculation::where('speculation_name','Cacao')->first()->id]])->first() :  Year::find(session()->get('year_id'));
    
    	$agribusiness = Agribusiness::find($agribusinessId);

        return $agribusiness->storages->reduce(function ($total, $storage) use ($years) {
            return $storage->verifiedPurchases->reduce(function ($total, $verified_purchase) use ($years) {
                return $total + ($verified_purchase->items->reduce(function ($t, $Verified_purchase_item) use ($years) {
                        $year = Year::find($Verified_purchase_item->purchaseItem->purchase->year_id);
                        if($Verified_purchase_item->status=='CORRECT' && $year->speculation->speculation_name==$years->speculation->speculation_name)
                            return $t + $Verified_purchase_item->purchaseItem->weight;
                    }, 0));
            }, 0);
        }, 0);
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
