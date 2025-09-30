<?php

namespace App\Models;

class Departement extends Model
{
    /**
     * Override parent model UUID behavior for auto-incrementing ID
     */
    protected $keyType = 'int';
    
    public $incrementing = true;

    /**
     * Override the parent boot method to prevent UUID generation
     */
    protected static function booted()
    {
        // Don't call parent boot to avoid UUID generation
    }

    public function farmers()
    {
        return $this->hasMany(Farmer::class, 'departement', 'name');
    }

    public function delegation()
    {
        return $this->belongsTo(Delegation::class,'delegation_id','identifier');
    }
}

