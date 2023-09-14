<?php

namespace App\Models;


class PurchaseItem extends Model
{

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function sealed()
    {
        return $this->belongsTo(Sealed::class,'code','code');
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
            return "chargé";
        } else {
            return "non chargé";
        }

        // Ajoutez une condition ici pour prendre en compte la recherche sur le statut
        if ($this->search === 'chargé') {
            return "chargé";
        } elseif ($this->search === 'non chargé') {
            return "non chargé";
        }
    }
}
