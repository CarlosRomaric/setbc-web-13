<?php

namespace App\Nova\Filters;

use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;
use Illuminate\Support\Facades\DB;

class PurchasesWithDuplicateCodes extends Filter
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
    public $name = 'Duplicate Purchases';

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
            // Filter purchases that have duplicate codes within their purchase items
            return $query->whereIn('purchases.id', function ($subquery) {
                $subquery->select('purchase_id')
                    ->from('purchase_items')
                    ->groupBy('purchase_id', 'code')
                    ->havingRaw('COUNT(code) > 1');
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
