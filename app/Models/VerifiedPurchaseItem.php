<?php

namespace App\Models;

use DateTimeInterface;

class VerifiedPurchaseItem extends Model
{
    protected $dates = [
        'created_at',
        'updated_at'
    ];

    protected function serializeDate(DateTimeInterface $date)
    {

        return $date->format('Y-m-d H:i:s'); 
    }

    public function verifiedPurchase()
    {
        return $this->belongsTo(VerifiedPurchase::class);
    }

    public function purchaseItem()
    {
        return $this->belongsTo(PurchaseItem::class);
    }
}