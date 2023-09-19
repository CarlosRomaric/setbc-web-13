<?php

namespace App\Models;

use App\Models\User;

class OperationsDelegate extends Model
{
    public function delegue(){
        return $this->belongsTo(User::class,'delegue_id');
    }

    public function initiator(){
        return $this->belongsTo(User::class,'initiator_id');
    }
}
