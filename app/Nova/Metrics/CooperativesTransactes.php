<?php

namespace App\Nova\Metrics;

use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Metrics\Value;
use Carbon\Carbon;
use App\Models\Purchase;
use Log;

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
        // Get the timezone from the request or default to 'UTC' if not set
        $timezone = $request->get('timezone', 'UTC');
        
        // Get the current time based on the timezone
        $now = Carbon::now($timezone);
    
        // Determine the start and end dates based on the selected range
        switch ($request->get('range')) {
            case 'TODAY':
                $start = $now->copy()->startOfDay();
                $end = $now->copy()->endOfDay();
                $previousStart = $start->copy()->subDay();
                $previousEnd = $end->copy()->subDay();
                break;
            case 'Yesterday':
                $start = $now->copy()->subDay()->startOfDay();
                $end = $now->copy()->subDay()->endOfDay();
                $previousStart = $start->copy()->subDay();
                $previousEnd = $end->copy()->subDay();
                break;
            case '30':
                $start = $now->copy()->subDays(30)->startOfDay();
                $end = $now->copy()->endOfDay();
                $previousStart = $start->copy()->subDays(30);
                $previousEnd = $end->copy()->subDays(30);
                break;
            case '60':
                $start = $now->copy()->subDays(60)->startOfDay();
                $end = $now->copy()->endOfDay();
                $previousStart = $start->copy()->subDays(60);
                $previousEnd = $end->copy()->subDays(60);
                break;
            case '365':
                $start = $now->copy()->subDays(365)->startOfDay();
                $end = $now->copy()->endOfDay();
                $previousStart = $start->copy()->subDays(365);
                $previousEnd = $end->copy()->subDays(365);
                break;
            case 'MTD': // Month To Date
                $start = $now->copy()->startOfMonth();
                $end = $now->copy()->endOfDay();
                // Previous month to date
                $previousStart = $now->copy()->subMonth()->startOfMonth();
                $previousEnd = $now->copy()->subMonth()->endOfMonth();
                break;
            case 'QTD': // Quarter To Date
                $start = $now->copy()->firstOfQuarter();
                $end = $now->copy()->endOfDay();
                // Previous quarter to date
                $previousStart = $now->copy()->subQuarter()->firstOfQuarter();
                $previousEnd = $now->copy()->subQuarter()->endOfQuarter();
                break;
            case 'YTD': // Year To Date
                $start = $now->copy()->startOfYear();
                $end = $now->copy()->endOfDay();
                // Previous year to date
                $previousStart = $now->copy()->subYear()->startOfYear();
                $previousEnd = $now->copy()->subYear()->endOfYear();
                break;
            default:
                // Default to the last 30 days if no valid range is provided
                $start = $now->copy()->subDays(30)->startOfDay();
                $end = $now->copy()->endOfDay();
                $previousStart = $start->copy()->subDays(30);
                $previousEnd = $end->copy()->subDays(30);
                break;
        }
    
        // Log date range
        Log::info("date-request-log");
        Log::info($start);
        Log::info($end);
        
        // Get the current value for the given range
        $agribusinessCount = Purchase::whereHas('user', function ($query) {
                $query->whereNotNull('agribusiness_id');
            })
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->whereBetween('purchases.created_at', [$start, $end])
            ->distinct('users.agribusiness_id')
            ->count('users.agribusiness_id');
    
        // Get the value from the previous period for comparison
        $previousAgribusinessCount = Purchase::whereHas('user', function ($query) {
                $query->whereNotNull('agribusiness_id');
            })
            ->join('users', 'purchases.user_id', '=', 'users.id')
            ->whereBetween('purchases.created_at', [$previousStart, $previousEnd])
            ->distinct('users.agribusiness_id')
            ->count('users.agribusiness_id');
    
        // Return the result with percentage change
        return $this->result($agribusinessCount)
            ->previous($previousAgribusinessCount); // Add comparison to the previous period
    }

    /**
     * Get the ranges available for the metric.
     *
     * @return array
     */
    public function ranges()
    {
        return [
            'TODAY' => __('Today'),
            'Yesterday' => __('Yesterday'),
            30 => __('30 Days'),
            60 => __('60 Days'),
            365 => __('365 Days'),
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
