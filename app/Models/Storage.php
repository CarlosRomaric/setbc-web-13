<?php

namespace App\Models;
use App\Models\ChargementItem;

class Storage extends Model
{
    use RetrievingByTypeTrait;

    protected $appends = [
        'cacao_stock',
        'cafe_stock',
    ];

    protected $hidden = [
        'cafe_stock',
        'cacao_stock',
    ];

    public function agribusiness()
    {
        return $this->belongsTo(Agribusiness::class);
    }

    public function buyer()
    {
        return $this->belongsTo(Buyer::class);
    }

    public function chargements()
    {
        return $this->belongsToMany(Chargement::class, 'storage_chargement', 'storage_id', 'chargement_id')->withTimestamps();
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
            if(!is_null($verifiedPurchase->purchase))
            {
                if(!is_null($verifiedPurchase->purchase->year))
                {
                    if ($speculation->id == $verifiedPurchase->purchase->year->speculation->id) {
                        $t = 0;
                        foreach ($verifiedPurchase->items as $item) {
        
                            $t += $item->purchaseItem->weight;
                        }
                        $total += $t;
                    } 
                }
                

            }

        }

        $total_charged_weight = ChargementItem::getTotalWeightChargedByStore($this->id,$speculation->id);

        $remaining_weight = abs($total - $total_charged_weight);

        return (float) number_format((float) $remaining_weight, 2, '.', '');
    }
}
