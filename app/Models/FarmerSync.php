<?php

namespace App\Models;


class FarmerSync extends Model
{
    protected $fillable = [
        'id',
        'user_id',
        'farmer_id',
        'action',
        'synced_at'
    ];

    protected $casts = [
        'synced_at' => 'datetime'
    ];
}
