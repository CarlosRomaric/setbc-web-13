<?php

namespace App\Models;


class PurchaseItem extends Model
{

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function verifiedPurchaseItem()
    {
        return $this->hasMany(VerifiedPurchaseItem::class);
    }
}
