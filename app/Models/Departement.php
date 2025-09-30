<?php

namespace App\Models;

use Illuminate\Support\Str;

class Departement extends Model
{
    /**
     * Override parent model UUID behavior for auto-incrementing ID
     */
    protected $keyType = 'int';
    
    public $incrementing = true;

    /**
     * Override the parent boot method to prevent UUID generation for this model
     */
    public static function boot()
    {
        parent::boot();
        
        // Remove the creating event listener that adds UUID
        static::getEventDispatcher()->forget('eloquent.creating: ' . static::class);
        
        // Re-register without UUID generation
        static::creating(function ($model) {
            // Do nothing - let the database handle the auto-increment ID
        });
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

