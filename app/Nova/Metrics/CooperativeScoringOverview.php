<?php

namespace App\Nova\Metrics;

use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Metrics\Value;
use Illuminate\Support\Facades\Redis;
use App\Models\Agribusiness;

class CooperativeScoringOverview extends Value
{
    /**
     * The displayable name of the metric
     *
     * @var string
     */
    public $name = 'Cooperative Scoring Overview';

    /**
     * Calculate the value of the metric.
     *
     * @param  \Laravel\Nova\Http\Requests\NovaRequest  $request
     * @return mixed
     */
    public function calculate(NovaRequest $request)
    {
        $totalCooperatives = Agribusiness::count();
        $totalTransactions = 0;
        
        // Get all scoring keys from Redis
        $keys = Redis::keys('scoring:coop:*');
        $scoredCooperatives = count($keys);
        
        foreach ($keys as $key) {
            $data = Redis::get($key);
            if ($data) {
                $scoringData = json_decode($data, true);
                
                // Sum up transactions
                if (isset($scoringData['number_of_transactions'])) {
                    $totalTransactions += $scoringData['number_of_transactions'];
                }
            }
        }
        
        $percentageScored = $totalCooperatives > 0 
            ? round(($scoredCooperatives / $totalCooperatives) * 100, 1) 
            : 0;
        
        return $this->result($scoredCooperatives)
            ->suffix("of {$totalCooperatives} cooperatives scored ({$percentageScored}%)");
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
        return 'cooperative-scoring-overview';
    }
}