<?php

namespace App\Models;

use DateTimeInterface;

class Plot extends Model
{
    use RetrievingByTypeTrait;

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    public function farmer()
    {
        return $this->belongsTo(Farmer::class);
    }

    public function culture()
    {
        return $this->belongsTo(Culture::class);
    }
}
