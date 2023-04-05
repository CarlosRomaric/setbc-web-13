<?php

namespace App\Models;

use DateTimeInterface;

class Order extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

}