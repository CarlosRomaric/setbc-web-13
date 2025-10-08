<?php

namespace App\Nova\Filters;

use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

class ActivityDeviceSerialFilter extends Filter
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
    public $name = 'Device Serial';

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
                    device_serial NVARCHAR(MAX) '$.headers.\"device-serial\"'
                ) AS json_data
                WHERE json_data.device_serial = ?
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
