<?php

namespace App\Models;

class Certification extends Model
{

    public function speculation()
    {
        return $this->belongsTo(Speculation::class);
    }
}
