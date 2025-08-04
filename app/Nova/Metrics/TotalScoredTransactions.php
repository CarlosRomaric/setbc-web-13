<?php

namespace App\Nova\Metrics;

use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Metrics\Value;
use Illuminate\Support\Facades\Redis;

class TotalScoredTransactions extends Value
{
    /**
     * The displayable name of the metric
     *
     * @var string
     */
    public $name = 'Total Scored Transactions';

    /**
     * Calculate the value of the metric.
     *
     * @param  \Laravel\Nova\Http\Requests\NovaRequest  $request
     * @return mixed
     */
    public function calculate(NovaRequest $request)
    {
        $totalTransactions = 0;
        $totalAmount = 0;
        
        // Get all scoring keys from Redis
        $keys = Redis::keys('scoring:coop:*');
        
        foreach ($keys as $key) {
            $data = Redis::get($key);
            if ($data) {
                $scoringData = json_decode($data, true);
                
                if (isset($scoringData['number_of_transactions'])) {
                    $totalTransactions += $scoringData['number_of_transactions'];
                }
                
                if (isset($scoringData['total_amount'])) {
                    $totalAmount += $scoringData['total_amount'];
                }
            }
        }
        
        return $this->result($totalTransactions)
            ->format('0,0')
            ->suffix('transactions (' . number_format($totalAmount) . ' FCFA)');
    }

    /**
     * Get the ranges available for the metric.
     *
     * @return array
     */
    public function ranges()
    {
        return [
            'ALL' => __('All Time'),
        ];
    }

    /**
     * Determine for how many minutes the metric should be cached.
     *
     * @return  \DateTimeInterface|\DateInterval|float|int
     */
    public function cacheFor()
    {
        return now()->addMinutes(5);
    }

    /**
     * Get the URI key for the metric.
     *
     * @return string
     */
    public function uriKey()
    {
        return 'total-scored-transactions';
    }
}