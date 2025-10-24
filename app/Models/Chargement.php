<?php

namespace App\Models;


class Chargement extends Model
{
    protected $casts = [
        'chargement_items_count' => 'integer',
    ];

    public function storages()
    {
        return $this->belongsToMany(Storage::class, 'storage_chargement', 'chargement_id', 'storage_id');
    }

    public function getQuantityAttribute($quantity) 
    {
        return (float) $quantity;
    }
    public function getLoadQuantityAttribute($load_quantity) 
    {
        return (float) $load_quantity;
    }

    public function chargementItems()
    {
        return $this->hasMany(ChargementItem::class);
    }


    public function getLoadedQuantity()
    {
        return $this->chargementItems->reduce(function($t,$chargementItem){
            return $t + $chargementItem->weight;
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function speculation()
    {
        return $this->belongsTo(Speculation::class);
    }

    public function certification()
    {
        return $this->belongsTo(Certification::class);
    }

    public function year()
    {
        return $this->belongsTo(Year::class);
    }
}