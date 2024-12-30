<?php


namespace App\Models;
use App\Actions\GetSelectedYear;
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

        // Get the agribusiness ID by reference
        $agribusinessId = DB::table('agribusinesses')
            ->where('id', $agribusinessId)
            ->value('id');
    
        if (!$agribusinessId) {
            return "Agribusiness not found.";
        }
    
        // Get the delegate user IDs for the agribusiness
        $delegateUserIds = DB::table('users')
            ->where('agribusiness_id', $agribusinessId)
            ->where('type', 'delegue')
            ->pluck('id');
    
        // Calculate total purchased (quantite achete)
        $totalAchete = DB::table('purchase_items')
            ->whereIn('purchase_id', function ($query) use ($delegateUserIds) {
                $query->select('id')
                    ->from('purchases')
                    ->whereIn('user_id', $delegateUserIds);
            })
            ->sum('weight');
    
        // Get the ADG user IDs for the agribusiness
        $adgUserIds = DB::table('users')
            ->where('agribusiness_id', $agribusinessId)
            ->where('type', 'ADG')
            ->pluck('id');
    
        // Calculate total charged (quantite charge)
        $totalCharge = DB::table('chargements')
            ->whereIn('user_id', $adgUserIds)
            ->sum('load_quantity');
    
        // Calculate stock real
        $stockReal = $totalAchete - $totalCharge;
    
        return $stockReal;
    }

    public static function agribusinessUnVerifiedStock($agribusinessId)
    {
        $users = User::where('agribusiness_id', '=', $agribusinessId)->pluck('id')->toArray();
        $purchase = PurchaseItem::with('purchase')
            ->whereHas('purchase.user', function ($q) use ($users) {
                return $q->whereIn('id', $users);
            })
            ->get();

        return $purchase->reduce(fn ($total, $item) => $total + $item->weight, 0);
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

        return $purchases->reduce(fn ($total, $item) => $total + $item->purchaseItem->weight, 0);
    }

    public static function buyerUnVerifiedStock($buyerId)
    {
        $users = User::where('buyer_id', '=', $buyerId)->pluck('id')->toArray();
        $purchase = PurchaseItem::with('purchase')
            ->whereHas('purchase.user', function ($q) use ($users) {
                return $q->whereIn('id', $users);
            })
            ->get();

        return $purchase->reduce(fn ($total, $item) => $total + $item->weight, 0);
    }

}
