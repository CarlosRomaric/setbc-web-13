<?php

namespace App\Models;

use DateTimeInterface;

class QuotaFarmer extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    public function Farmer()
    {
        return $this->belongsTo(Farmer::class);
    }
}
