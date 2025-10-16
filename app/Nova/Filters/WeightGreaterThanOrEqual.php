<?php

namespace App\Nova\Filters;

use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

class WeightGreaterThanOrEqual extends Filter
{
    /**
     * The filter's component.
     *
     * @var string
     */
    public $component = 'text-filter';

    /**
     * The filter's name.
     *
     * @var string
     */
    public $name = 'Weight >=';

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
        if (is_numeric($value) && $value > 0) {
            return $query->where('weight', '>=', $value);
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
        return [];
    }
}
