<?php

namespace App\Nova\Filters;

use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

class ActivityAmountPushFilter extends Filter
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
    public $name = 'Amount Push';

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
        if ($value === 'zero') {
            // Filter for amount_push = 0
            return $query->whereRaw(
                "EXISTS (
                    SELECT 1
                    FROM OPENJSON(activity_input)
                    WITH (
                        amount_push INT '$.parameters.amount_push'
                    ) AS json_data
                    WHERE json_data.amount_push = 0
                )"
            );
        } elseif ($value === 'greater_than_zero') {
            // Filter for amount_push > 0
            return $query->whereRaw(
                "EXISTS (
                    SELECT 1
                    FROM OPENJSON(activity_input)
                    WITH (
                        amount_push INT '$.parameters.amount_push'
                    ) AS json_data
                    WHERE json_data.amount_push > 0
                )"
            );
        } elseif ($value === 'has_amount') {
            // Filter for records that have amount_push field (regardless of value)
            return $query->whereRaw(
                "EXISTS (
                    SELECT 1
                    FROM OPENJSON(activity_input)
                    WITH (
                        amount_push NVARCHAR(MAX) '$.parameters.amount_push'
                    ) AS json_data
                    WHERE json_data.amount_push IS NOT NULL
                )"
            );
        } elseif ($value === 'null_or_missing') {
            // Filter for records without amount_push or null
            return $query->whereRaw(
                "NOT EXISTS (
                    SELECT 1
                    FROM OPENJSON(activity_input)
                    WITH (
                        amount_push NVARCHAR(MAX) '$.parameters.amount_push'
                    ) AS json_data
                    WHERE json_data.amount_push IS NOT NULL
                )"
            );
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
            'Amount Push = 0' => 'zero',
            'Amount Push > 0' => 'greater_than_zero',
            'Has Amount Push' => 'has_amount',
            'No Amount Push' => 'null_or_missing',
        ];
    }
}
