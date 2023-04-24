<?php

namespace App\Models;

use DateTimeInterface;
use Models\AgribusinessSign;
class Delegation extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    
    public function agribusiness()
    {
        return $this->hasMany(Agribusiness::class);
    }

    public function cities()
    {
        return $this->hasMany(Citie::class);
    }

    
    public function departements()
    {
        return $this->hasMany(Agribusiness::class);
    }

 
}