<?php

namespace App\Models;

use DateTimeInterface;

class PurchaseItem extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function verifiedPurchaseItem()
    {
        return $this->hasMany(VerifiedPurchaseItem::class);
    }
}
