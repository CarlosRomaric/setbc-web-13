<?php

namespace App\Models;

class OperationsDelegate extends Model
{
    public function user(){
        return $this->belongsTo(User::class);
    }
}
