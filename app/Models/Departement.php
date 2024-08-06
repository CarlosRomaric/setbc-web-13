<?php

namespace App\Models;

class Departement extends Model
{

    public function farmers()
    {
        return $this->hasMany(Farmer::class, 'departement', 'name');
    }

    public function delegation()
    {
        return $this->belongsTo(Delegation::class,'delegation_id','identifier');
    }
}

