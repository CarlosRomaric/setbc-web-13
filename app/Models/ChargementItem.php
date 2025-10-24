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

    public function chargement()
    {
        return $this->belongsTo(Purchase::class);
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
        return $this->belongsTo(Sealed::class, 'sealed_id');
    }

    public function purchaseItem()
    {
        return $this->hasOneThrough(
            PurchaseItem::class,
            Sealed::class,
            'id',          // Foreign key on Sealed table
            'code',        // Foreign key on PurchaseItem table
            'sealed_id',   // Local key on ChargementItem table
            'code'         // Local key on Sealed table
        );
    }

    public static function getTotalWeightChargedByStore($store_id,$speculation_id)
    {
        return self::where('storage_id',$store_id)->whereHas('chargements',function($query) use ($speculation_id){
            $query->where('speculation_id',$speculation_id);
        })->sum('weight');
    }
}
