<?php

namespace App\Models;

class Alert extends Model
{

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

}
