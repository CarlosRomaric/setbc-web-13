<?php

namespace App\Models;

use DateTimeInterface;

class Storage extends Model
{
    use RetrievingByTypeTrait;

    protected $appends = [
        'cacao_stock',
        'cafe_stock',
    ];

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    public function agribusiness()
    {
        return $this->belongsTo(Agribusiness::class);
    }

    public function buyer()
    {
        return $this->belongsTo(Buyer::class);
    }

    public function verifiedPurchases()
    {
        return $this->hasMany(VerifiedPurchase::class);
    }

    public function getCafeStockAttribute()
    {
        return $this->getStockBySpeculation('Café');
    }

    public function getCacaoStockAttribute()
    {
        return $this->getStockBySpeculation('Cacao');
    }

    private function getStockBySpeculation($speculationName)
    {
        $speculation = Speculation::query()->where('speculation_name', '=', $speculationName)->first();
        $total = 0;
        foreach ($this->verifiedPurchases()->get() as $verifiedPurchase) {
            if ($speculation->id == $verifiedPurchase->purchase->year->speculation->id) {
                $t = 0;
                foreach ($verifiedPurchase->items as $item) {
                    $t += $item->purchaseItem->weight;
                }
                $total += $t;
            }
        }

        return (float) number_format((float) $total, 2, '.', '');
    }
}