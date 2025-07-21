<?php

namespace App\Models;


class FarmerSync extends Model
{

    protected $table = 'farmer_syncs';

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function farmer()
    {
        return $this->belongsTo(Farmer::class);
    }

    protected $casts = [
        'synced_at' => 'datetime'
    ];
}
