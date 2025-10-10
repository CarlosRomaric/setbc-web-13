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
        $chargementItems = ChargementItem::with('sealed')->get();
        $codeChargement = $chargementItems->pluck('sealed.code')->toArray();
    
        if (in_array($this->code, $codeChargement)) {
            if ($this->search === 'chargé') {
                return "chargé";
            }
            return "chargé"; // Return "chargé" if the search is not specified or if it's "chargé"
        } else {
            if ($this->search === 'non chargé') {
                return "non chargé";
            }
            return "non chargé"; // Return "non chargé" if the search is not specified or if it's "non chargé"
        }
    }
    
}
