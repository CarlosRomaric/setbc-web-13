<?php

namespace App\Models;
use Log;
class PurchaseItem extends Model
{
    protected $appends = ['total_weight'];

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function sealed()
    {
        return $this->belongsTo(Sealed::class,'code','code');
    }

    public function getTotalWeightAttribute()
    {

        return $this->select('weight')->where('code',$this->sealed->code)->sum('weight');
    }

    public function verifiedPurchaseItem()
    {
        return $this->hasMany(VerifiedPurchaseItem::class);
    }
}
