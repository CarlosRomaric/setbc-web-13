<?php

namespace App\Models;

use Carbon\Carbon;

class Sealed extends Model
{

    /**
     * Même format que created_at dans App\Models\Model : sur SQL Server, une
     * date « Y-m-d » passée à une colonne datetime est lue selon la langue de
     * la connexion (jour et mois inversés en français).
     */
    public function setAutoCreatedAtAttribute($date)
    {
        if (is_null($date)) {
            $this->attributes['auto_created_at'] = null;
        } elseif (config('database.default') == 'mysql') {
            $this->attributes['auto_created_at'] = Carbon::parse($date)->format('Y-m-d H:i:s');
        } else {
            $this->attributes['auto_created_at'] = Carbon::parse($date)->format('Ymd H:i');
        }
    }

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
