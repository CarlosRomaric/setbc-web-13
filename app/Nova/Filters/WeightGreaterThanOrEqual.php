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
    public $component = 'select-filter';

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
        return $query->where('weight', '>=', $value);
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
            '10 kg' => 10,
            '20 kg' => 20,
            '30 kg' => 30,
            '40 kg' => 40,
            '50 kg' => 50,
            '60 kg' => 60,
            '70 kg' => 70,
            '80 kg' => 80,
            '90 kg' => 90,
            '100 kg' => 100,
        ];
    }
}
