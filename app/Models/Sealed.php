<?php

namespace App\Models;


class Sealed extends Model
{

    public function lot()
    {
        return $this->belongsTo(Lot::class);
    }

    public function purchaseItem()
    {
        return $this->hasMany(PurchaseItem::class, 'code', 'code');
    }

    public function chargementItem()
    {
        return $this->hasOne(ChargementItem::class);
    }


	public static function ssKey($digits_12)
    {
        $numbers = array_map('intval', str_split($digits_12));
        $sum = array_sum($numbers);
        $lastTwoDigits = substr($digits_12, -2);
        $digits_2 = intval($lastTwoDigits[0]) + intval($lastTwoDigits[1]);
        return sprintf('%02d',substr($digits_2+$sum%12,-2));
    }

}
