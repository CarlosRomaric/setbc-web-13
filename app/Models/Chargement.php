<?php

namespace App\Models;

use DateTimeInterface;
use PDF;
use Illuminate\Support\Facades\Mail;

class Chargement extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];


    public function storages()
    {
        return $this->belongsToMany(Storage::class, 'storage_chargement')->withTimestamps();
    }
    
    public function chargementItems()
    {
        return $this->hasMany(ChargementItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
    
    public function speculation()
    {
        return $this->belongsTo(Speculation::class);
    }
}