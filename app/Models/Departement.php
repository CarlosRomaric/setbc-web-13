<?php

namespace App\Models;

use DateTimeInterface;

class Departement extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    public function farmers()
    {
        return $this->hasMany(Farmer::class, 'departement', 'name');
    }
}

