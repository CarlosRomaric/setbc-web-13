<?php

namespace App\Nova\Metrics;

use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Metrics\Partition;
use Illuminate\Support\Facades\Redis;

class TopPerformingCooperatives extends Partition
{
    /**
     * The displayable name of the metric
     *
     * @var string
     */
    public $name = 'Top 10 Cooperatives by Transactions';

    /**
     * Calculate the value of the metric.
     *
     * @param  \Laravel\Nova\Http\Requests\NovaRequest  $request
     * @return mixed
     */
    public function calculate(NovaRequest $request)
    {
        $cooperatives = [];
        
        // Get all scoring keys from Redis
        $keys = Redis::keys('scoring:coop:*');
        
        foreach ($keys as $key) {
            $data = Redis::get($key);
            if ($data) {
                $scoringData = json_decode($data, true);
                
                $cooperatives[] = [
                    'name' => $scoringData['agribusiness_name'] ?? 'Unknown',
                    'reference' => $scoringData['agribusiness_reference'] ?? 'Unknown',
                    'transactions' => $scoringData['number_of_transactions'] ?? 0,
                ];
            }
        }
        
        // Sort by number of transactions (descending)
        usort($cooperatives, function($a, $b) {
            return $b['transactions'] - $a['transactions'];
        });
        
        // Take top 10
        $cooperatives = array_slice($cooperatives, 0, 10);
        
        // Format for partition display
        $result = [];
        foreach ($cooperatives as $coop) {
            $label = $coop['name'] . ' (' . number_format($coop['transactions']) . ' transactions)';
            $result[$label] = $coop['transactions'];
        }
        
        return $this->result($result);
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
        return 'top-performing-cooperatives';
    }
}