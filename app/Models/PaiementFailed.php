<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

class PaiementFailed extends Model
{
	protected $table = 'paiement_failed';

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function agribusiness()
    {
        return $this->hasOneThrough(
            Agribusiness::class,
            User::class,
            'id',              // Foreign key on users table
            'id',              // Foreign key on agribusinesses table
            'user_id',         // Local key on paiement_failed table
            'agribusiness_id'  // Local key on users table
        );
    }

    public function delegation()
    {
        return $this->hasOneThrough(
            Delegation::class,
            User::class,
            'id',            // Foreign key on users table
            'id',            // Foreign key on delegations table
            'user_id',       // Local key on paiement_failed table
            'delegation_id'  // Local key on users table
        );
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

   		return $builder;
    }

    public function farmer()
    {
        return $this->belongsTo(Farmer::class,'receiver','phone');
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class, 'reference', 'reference');
    }

}
