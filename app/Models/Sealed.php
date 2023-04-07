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
}
