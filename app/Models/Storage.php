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
        // TODO: optimize stock calculation query and re-enable
        return 0.0;
    }
}
