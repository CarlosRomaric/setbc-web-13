<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model as EloquentModel;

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
    public static function boot()
    {
        // Call Eloquent's boot, not our custom Model's boot which adds UUID
        EloquentModel::boot();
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

