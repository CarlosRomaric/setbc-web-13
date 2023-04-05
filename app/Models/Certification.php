<?php

namespace App\Models;

use DateTimeInterface;

class Certification extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }
    
    public function speculation()
    {
        return $this->belongsTo(Speculation::class);
    }
}
