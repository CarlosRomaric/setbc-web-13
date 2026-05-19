<?php

namespace App\Models;

class VerifiedPurchase extends Model
{
    public static function boot()
    {
        parent::boot();

        static::deleting(function ($verifiedPurchase) {
            $verifiedPurchase->items()->delete();
        });
    }

    public function storage()
    {
        return $this->belongsTo(Storage::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function items()
    {
        return $this->hasMany(VerifiedPurchaseItem::class);
    }
}
