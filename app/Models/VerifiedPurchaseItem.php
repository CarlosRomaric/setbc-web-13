<?php

namespace App\Models;


class VerifiedPurchaseItem extends Model
{

    public function verifiedPurchase()
    {
        return $this->belongsTo(VerifiedPurchase::class);
    }

    public function purchaseItem()
    {
        return $this->belongsTo(PurchaseItem::class);
    }
}
