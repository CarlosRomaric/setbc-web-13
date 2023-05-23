<?php

namespace App\Models;


class Rechargement extends Model
{

	public function user()
    {
    	return $this->belongsTo(User::class);
    }

}
