<?php

namespace App\Models;

use DateTimeInterface;
use DB;

class Rechargement extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

	public function user() {
    	return $this->belongsTo(User::class);
    }

}
