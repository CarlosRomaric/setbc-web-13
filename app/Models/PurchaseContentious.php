<?php

namespace App\Models;


class PurchaseContentious extends Model
{

    public function user()
    {
        return $this->belongsTo(User::class);
    }

}
