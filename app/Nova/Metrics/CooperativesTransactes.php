<?php

namespace App\Nova\Metrics;

use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Metrics\Value;
use Carbon\Carbon;
use App\Models\Purchase;

class CooperativesTransactes extends Value
{
    /**
     * Calculate the value of the metric.
     *
     * @param  \Laravel\Nova\Http\Requests\NovaRequest  $request
     * @return mixed
     */
    public function calculate(NovaRequest $request)
    {
        // Determine the start and end dates based on the range
        $start = Carbon::parse($request->rangeStart);
        $end = Carbon::parse($request->rangeEnd);

        $agribusinessCount = Purchase::whereHas('user', function ($query) {
            $query->whereNotNull('agribusiness_id');
        })
        ->join('users', 'purchases.user_id', '=', 'users.id')
        ->whereBetween('purchases.created_at', [$start, $end])
        ->distinct('users.agribusiness_id')
        ->count('users.agribusiness_id');

        return $this->result($agribusinessCount);    
    }

    /**
     * Get the ranges available for the metric.
     *
     * @return array
     */
    public function ranges()
    {
        return [
            30 => __('30 Days'),
            60 => __('60 Days'),
            365 => __('365 Days'),
            'TODAY' => __('Today'),
            'MTD' => __('Month To Date'),
            'QTD' => __('Quarter To Date'),
            'YTD' => __('Year To Date'),
        ];
    }

    /**
     * Determine for how many minutes the metric should be cached.
     *
     * @return  \DateTimeInterface|\DateInterval|float|int
     */
    public function cacheFor()
    {
        // return now()->addMinutes(5);
    }

    /**
     * Get the URI key for the metric.
     *
     * @return string
     */
    public function uriKey()
    {
        return 'cooperatives-transactes';
    }
}
