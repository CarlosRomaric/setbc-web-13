<?php

namespace App\Nova\Filters;

use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

class ActivityPathFilter extends Filter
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
    public $name = 'API Path';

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
                WITH (path NVARCHAR(MAX) '$.path') AS json_data
                WHERE json_data.path LIKE ?
            )",
            ["%{$value}%"]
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
            'Purchase SMS Store' => 'api/v1/purchase/sms/store',
            'Purchase Store' => 'api/v1/purchase/store',
            'Purchase (Any)' => 'api/v1/purchase/',
            'Scan Sealed' => 'api/v1/purchase/',
            'Farmers Sync' => 'api/v1/farmers-synchronisation',
            'Payment Offline' => 'api/v1/payment-offline-purchase',
            'Sealeds Sync' => 'api/v1/sync/sealeds',
        ];
    }
}
