<?php

namespace App\Nova\Filters;

use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;
use Illuminate\Support\Facades\DB;

class DuplicatePurchasesByAttributes extends Filter
{
    /**
     * The filter's component.
     *
     * @var string
     */
    public $component = 'select-filter';

    /**
     * The filter's name.
     *
     * @var string
     */
    public $name = 'Duplicate Purchases (Same User & Farmer)';

    /**
     * Apply the filter to the given query.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  mixed  $value
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function apply(Request $request, $query, $value)
    {
        if ($value) {
            // Filter purchases that share the same user_id, farmer_id, amount_push, and created_at (within same minute)
            return $query->whereIn('purchases.id', function ($subquery) {
                $subquery->select('p1.id')
                    ->from('purchases as p1')
                    ->join(DB::raw('purchases as p2'), function ($join) {
                        $join->on('p1.user_id', '=', 'p2.user_id')
                            ->on('p1.farmer_id', '=', 'p2.farmer_id')
                            ->on('p1.amount_push', '=', 'p2.amount_push')
                            ->on(DB::raw('CONVERT(varchar, p1.created_at, 120)'), '=', DB::raw('CONVERT(varchar, p2.created_at, 120)'))
                            ->on('p1.id', '<>', 'p2.id');
                    });
            });
        }

        return $query;
    }

    /**
     * Get the filter's available options.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function options(Request $request)
    {
        return [
            'Show Only' => true,
        ];
    }
}
