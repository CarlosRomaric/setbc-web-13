<?php

namespace App\Models;


class Plot extends Model
{
    use RetrievingByTypeTrait;


    public function farmer()
    {
        return $this->belongsTo(Farmer::class);
    }

    public function speculation()
    {
        return $this->belongsTo(Speculation::class);
    }
}
