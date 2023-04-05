<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;

class PaiementFailed extends Model
{ 

	protected $table = 'paiement_failed';

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

	public function scopeIsUnPaid(Builder $builder)
    {
    	return $builder->where('status', '=', 'IMPAYE');
    }

	public function scopeFromAgribusinessAndBuyer(Builder $builder) 
    {
   		if (auth()->user()->isBuyerAdmin() || auth()->user()->isAgribusinessAdmin()) {
            if (auth()->user()->isBuyerAdmin()) {
                return $builder->whereHas('user', function ($q) {
                    $q->where('buyer_id', '=', auth()->user()->buyer_id);
                });
            }

            if (auth()->user()->isAgribusinessAdmin()) {
                return $builder->whereHas('user', function ($q) {
                    $q->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
                });
            }
        }
    }

}
