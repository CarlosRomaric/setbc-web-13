<?php

namespace App\Models;


class Reclamation extends Model
{
    public function agribusiness()
    {
        return $this->belongsTo(Agribusiness::class);
    }

}
