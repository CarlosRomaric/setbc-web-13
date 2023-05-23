<?php

namespace App\Models;


class Year extends Model
{

    public function quotaFarmers()
    {
        return $this->hasMany(QuotaFarmer::class);
    }

    public function purchases()
    {
        return $this->hasMany(Purchase::class);
    }

    public function speculation()
    {
        return $this->belongsTo(Speculation::class);
    }
}
