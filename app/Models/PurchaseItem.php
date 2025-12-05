<?php

namespace App\Models;
use Log;
class PurchaseItem extends Model
{
    protected $appends = ['total_weight','type'];

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function sealed()
    {
        return $this->belongsTo(Sealed::class,'code','code');
    }

    public function chargementItem()
    {
        return $this->hasOneThrough(
            ChargementItem::class,
            Sealed::class,
            'code',        // Foreign key on Sealed table
            'sealed_id',   // Foreign key on ChargementItem table
            'code',        // Local key on PurchaseItem table
            'id'           // Local key on Sealed table
        );
    }


    public function getTotalWeightAttribute()
    {
        return $this->where('code',$this->code)->sum('weight');
    }
    public function getTypeAttribute()
    {
        $value = $this->purchase()->get(['type']);
        return $value[0]['type'];
    }

    public function verifiedPurchaseItem()
    {
        return $this->hasMany(VerifiedPurchaseItem::class);
    }

    public function getStatusAttribute()
    {
        // Use exists query instead of loading all chargement items into memory
        // This checks if this purchase item's code exists in any chargement via the sealed relationship
        $isCharged = ChargementItem::whereHas('sealed', function($query) {
            $query->where('code', $this->code);
        })->exists();

        if ($isCharged) {
            return "chargé";
        } else {
            return "non chargé";
        }
    }
    
}
