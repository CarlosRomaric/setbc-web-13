<?php

namespace App\Nova\Filters;

use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

class ActivityFarmerIdFilter extends Filter
{
    /**
     * The filter's component.
     *
     * @var string
     */
    public $component = 'text-filter';

    /**
     * The displayable name of the filter.
     *
     * @var string
     */
    public $name = 'Farmer ID';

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
        if (empty($value)) {
            return $query;
        }

        return $query->whereRaw(
            "EXISTS (
                SELECT 1
                FROM OPENJSON(activity_input)
                WITH (
                    farmer_id NVARCHAR(MAX) '$.parameters.farmer_id'
                ) AS json_data
                WHERE json_data.farmer_id = ?
            )",
            [$value]
        );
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
