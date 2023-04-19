<?php

namespace App\Models;

use DateTimeInterface;

class Year extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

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
