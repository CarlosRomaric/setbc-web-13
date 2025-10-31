<?php

namespace App\Nova\Filters;

use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;
use Illuminate\Support\Facades\DB;

class SealedWithDuplicateCodes extends Filter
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
    public $name = 'Duplicate Sealed Codes';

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
            // Filter sealed items that have duplicate codes
            return $query->whereIn('code', function ($subquery) {
                $subquery->select('code')
                    ->from('sealeds')
                    ->whereNotNull('code')
                    ->groupBy('code')
                    ->havingRaw('COUNT(*) > 1');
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
