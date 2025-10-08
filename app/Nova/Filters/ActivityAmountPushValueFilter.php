<?php

namespace App\Nova\Filters;

use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

class ActivityAmountPushValueFilter extends Filter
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
    public $name = 'Amount Push Value';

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

        // Check if value is numeric
        if (!is_numeric($value)) {
            return $query;
        }

        $amount = (int) $value;

        return $query->whereRaw(
            "EXISTS (
                SELECT 1
                FROM OPENJSON(activity_input)
                WITH (
                    amount_push INT '$.parameters.amount_push'
                ) AS json_data
                WHERE json_data.amount_push = ?
            )",
            [$amount]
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
