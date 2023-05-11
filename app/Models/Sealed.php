<?php

namespace App\Models;

use DateTimeInterface;

class Sealed extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    public function lot()
    {
        return $this->belongsTo(Lot::class);
    }
    
    public function purchaseItem()
    {
        return $this->belongsTo(PurchaseItem::class);
    }

	public function scopeFilterByDate($query, array $filters)
    {
        $query->when($filters['date'] ?? null, function ($query, $date) {
            $query->whereDate('created_at', '=', $date);
        });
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
