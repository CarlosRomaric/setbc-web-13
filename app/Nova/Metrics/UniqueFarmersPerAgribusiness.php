<?php

namespace App\Nova\Metrics;

use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Metrics\Value;
use App\Models\Purchase;
use App\Models\Agribusiness;

class UniqueFarmersPerAgribusiness extends Value
{
    /**
     * The displayable name of the metric.
     *
     * @var string
     */
    public $name = 'Unique Farmers';

    /**
     * The agribusiness ID to filter by
     *
     * @var string
     */
    protected $agribusinessId;

    /**
     * Create a new metric instance.
     *
     * @param  string|null  $agribusinessId
     * @return void
     */
    public function __construct($agribusinessId = null)
    {
        $this->agribusinessId = $agribusinessId;
    }

    /**
     * Calculate the value of the metric.
     *
     * @param  \Laravel\Nova\Http\Requests\NovaRequest  $request
     * @return mixed
     */
    public function calculate(NovaRequest $request)
    {
        $agribusinessId = $this->agribusinessId ?? $request->resourceId;

        if (!$agribusinessId) {
            return $this->result(0)->suffix('farmers');
        }

        $query = Purchase::query()
            ->select('farmer_id')
            ->distinct()
            ->whereHas('user', function ($q) use ($agribusinessId) {
                $q->where('agribusiness_id', $agribusinessId)
                  ->where('type', 'DELEGUE');
            });

        $uniqueFarmersCount = $query->count();

        return $this->result($uniqueFarmersCount)
            ->suffix('farmers')
            ->format('0,0');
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
            90 => __('90 Days'),
            365 => __('365 Days'),
            'TODAY' => __('Today'),
            'YESTERDAY' => __('Yesterday'),
            'MTD' => __('Month To Date'),
            'QTD' => __('Quarter To Date'),
            'YTD' => __('Year To Date'),
        ];
    }

    /**
     * Get the URI key for the metric.
     *
     * @return string
     */
    public function uriKey()
    {
        return 'unique-farmers-per-agribusiness';
    }
}
