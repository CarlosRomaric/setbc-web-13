<?php

namespace App\Models;
use App\Models\ChargementItem;
use Illuminate\Support\Facades\DB;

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

    /**
     * Cache speculation lookups to avoid repeated queries.
     */
    private static $speculationCache = [];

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
        if (!isset(self::$speculationCache[$speculationName])) {
            self::$speculationCache[$speculationName] = Speculation::query()
                ->where('speculation_name', '=', $speculationName)
                ->first();
        }

        $speculation = self::$speculationCache[$speculationName];

        if (!$speculation) {
            return 0.0;
        }

        // Single query: sum weights via joins instead of N+1 loops
        $total = (float) $this->verifiedPurchases()
            ->join('purchases', 'verified_purchases.purchase_id', '=', 'purchases.id')
            ->join('years', 'purchases.year_id', '=', 'years.id')
            ->join('verified_purchase_items', 'verified_purchases.id', '=', 'verified_purchase_items.verified_purchase_id')
            ->join('purchase_items', 'verified_purchase_items.purchase_item_id', '=', 'purchase_items.id')
            ->where('years.speculation_id', '=', $speculation->id)
            ->sum('purchase_items.weight');

        $total_charged_weight = ChargementItem::getTotalWeightChargedByStore($this->id, $speculation->id);

        $remaining_weight = abs($total - $total_charged_weight);

        return (float) number_format((float) $remaining_weight, 2, '.', '');
    }
}
