<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SealedFormatAuthorization extends Model
{
    public $timestamps = false;
    protected $fillable = ['agribusiness_id', 'format'];
}
