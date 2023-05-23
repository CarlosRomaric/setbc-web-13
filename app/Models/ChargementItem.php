<?php

namespace App\Models;

class ChargementItem extends Model
{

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
