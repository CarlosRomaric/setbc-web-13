<?php

namespace App\Models;

use DateTimeInterface;
use PDF;
use Illuminate\Support\Facades\Mail;

class SealedBadge extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];


    public function Sealeds()
    {
        return $this->hasMany(Sealed::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

}