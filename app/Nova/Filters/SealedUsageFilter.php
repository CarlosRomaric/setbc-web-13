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
        if ($value === 'USED') {
            // Show only sealeds with status 'USED'
            return $query->where('statut', 'USED');
        } elseif ($value === 'NO USED') {
            // Show only sealeds with status 'NO USED'
            return $query->where('statut', 'NO USED');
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
            'USED' => 'USED',
            'NO USED' => 'NO USED',
        ];
    }
}
