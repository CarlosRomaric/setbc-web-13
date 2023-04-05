<?php

namespace App\Models;

use DateTimeInterface;

class Alert extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

}