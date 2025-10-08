<?php

namespace App\Nova\Filters;

use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

class ActivityOriginFilter extends Filter
{
    /**
     * The filter's component.
     *
     * @var string
     */
    public $component = 'select-filter';

    /**
     * The displayable name of the filter.
     *
     * @var string
     */
    public $name = 'Origin';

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
        return $query->whereRaw(
            "EXISTS (
                SELECT 1
                FROM OPENJSON(activity_input)
                WITH (origin NVARCHAR(MAX) '$.parameters.origin') AS json_data
                WHERE json_data.origin = ?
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
        return [
            'OFFLINE' => 'OFFLINE',
            'ONLINE' => 'ONLINE',
            'SMS' => 'SMS',
        ];
    }
}
