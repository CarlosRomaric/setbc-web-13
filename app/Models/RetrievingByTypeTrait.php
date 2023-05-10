<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

trait RetrievingByTypeTrait
{
    /**
     * @param Builder $builder
     */
    public function scopeRetrievingByType(Builder $builder)
    {
        if (auth()->user()->isBuyerAdmin() || auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdg()) {
            
            if (auth()->user()->isBuyerAdmin()) {
                $builder->where('buyer_id', '=', auth()->user()->buyer_id);
            }

            if (auth()->user()->isAgribusinessAdg()) {
                $builder->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
            }

            if (auth()->user()->isAgribusinessAdmin()) {
                $builder->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
            }
        }

        if (auth()->user()->isAdmin()) {
            $builder->whereHas('roles', function ($q) {
                $q->whereIn('name', ['ADMINISTRATEUR', 'ADMIN. COOPERATIVE', 'ADMIN. ACHETEUR', 'DELEGATION', 'DELEGUE', 'PISTEUR', 'MAGASINIER']);
            });
        }
    }

    /**
     * @param Builder $builder
     */
    public function scopeRetrievingFromFarmer(Builder $builder)
    {
        if (auth()->user()->isBuyerAdmin() || auth()->user()->isAgribusinessAdmin()) {
            if (auth()->user()->isBuyerAdmin()) {
                $builder->whereHas('farmer', function ($q) {
                    $q->where('buyer_id', '=', auth()->user()->buyer_id);
                });
            }

            if (auth()->user()->isAgribusinessAdmin()) {
                $builder->whereHas('farmer', function ($q) {
                    $q->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
                });
            }
        }
    }

    /**
     * @param Builder $builder
     */
    public function scopeRetrievingForAgribusinessAndBuyer(Builder $builder)
    {
        if (auth()->user()->isBuyerAdmin() || auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdg()) {
            if (auth()->user()->isBuyerAdmin()) {
                $builder->where('buyer_id', '=', auth()->user()->buyer_id);
            }

            if (auth()->user()->isAgribusinessAdg()) {
                $builder->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
            }

            if (auth()->user()->isAgribusinessAdmin()) {
                $builder->where('agribusiness_id', '=', auth()->user()->agribusiness_id);
            }
        }
    }

}
