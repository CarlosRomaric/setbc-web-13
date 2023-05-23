<?php

namespace App\Models;

use DateTimeInterface;

class QuotaFarmer extends Model
{

    public function Farmer()
    {
        return $this->belongsTo(Farmer::class);
    }
}
