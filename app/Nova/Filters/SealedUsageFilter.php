<?php

namespace App\Nova\Filters;

use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

class SealedUsageFilter extends Filter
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
    public $name = 'Sealed Usage';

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
        if ($value === 'used') {
            // Show only sealeds that are used (have purchase items)
            return $query->whereHas('purchaseItem');
        } elseif ($value === 'unused') {
            // Show only sealeds that are not used (no purchase items)
            return $query->whereDoesntHave('purchaseItem');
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
            'Used' => 'used',
            'Unused' => 'unused',
        ];
    }
}
