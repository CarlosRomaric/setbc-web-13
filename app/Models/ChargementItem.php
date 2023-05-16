<?php

namespace App\Models;
use DateTimeInterface;

class ChargementItem extends Model
{
    protected $dates = [
        'created_at',
        'updated_at'
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    public function chargement()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function storage()
    {
        return $this->belongsTo(Storage::class);
    }
    
    public function user()
    {
        return $this->belongsTo(User::class);
    }
    
    public function sealed()
    {
        return $this->belongsTo(Sealed::class);
    }
}
