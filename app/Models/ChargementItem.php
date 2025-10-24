<?php

namespace App\Models;

class ChargementItem extends Model
{
    protected $appends = ['code'];

    public function getWeightAttribute($weight)
    {
        return (float) $weight;
    }

    public function getCodeAttribute()
    {
        if(!is_null($this->sealed))
        {
            $code = $this->sealed->code;
        }else{
            $code = '';
        }
        
        return $code;
    }

    public function chargements()
    {
        return $this->belongsTo(Chargement::class,'chargement_id');
    }

    public function storage()
    {
        return $this->belongsTo(Storage::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function sealed()
    {
        return $this->belongsTo(Sealed::class);
    }

    public function relatedPurchases()
    {
        // Get purchases through the sealed code
        // ChargementItem->sealed->code matches PurchaseItem->code
        $sealedCode = $this->sealed ? $this->sealed->code : null;

        return $this->hasMany(Purchase::class, 'id', 'id')
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->where('purchase_items.code', $sealedCode)
            ->select('purchases.*')
            ->distinct();
    }

    public static function getTotalWeightChargedByStore($store_id,$speculation_id)
    {
        return self::where('storage_id',$store_id)->whereHas('chargements',function($query) use ($speculation_id){
            $query->where('speculation_id',$speculation_id);
        })->sum('weight');
    }
}
