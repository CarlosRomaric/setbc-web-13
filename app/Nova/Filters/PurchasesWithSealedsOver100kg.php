<?php

namespace App\Nova\Filters;

use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;
use Illuminate\Support\Facades\DB;

class PurchasesWithSealedsOver100kg extends Filter
{
    /**
     * The filter's component.
     *
     * @var string
     */
    public $component = 'select-filter';

    /**
     * The filter's name.
     *
     * @var string
     */
    public $name = 'Sealeds Weight';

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
        // Get purchase IDs that have sealeds with total weight exceeding the threshold
        $purchaseIds = DB::table('purchase_items')
            ->join('sealeds', 'purchase_items.code', '=', 'sealeds.code')
            ->select('purchase_items.purchase_id')
            ->groupBy('purchase_items.purchase_id')
            ->havingRaw('SUM(purchase_items.weight) >= ?', [$value])
            ->pluck('purchase_id');

        return $query->whereIn('id', $purchaseIds);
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
            'Over 100 kg' => 100,
            'Over 200 kg' => 200,
            'Over 300 kg' => 300,
            'Over 500 kg' => 500,
            'Over 800 kg' => 800,
            'Over 1000 kg' => 1000,
        ];
    }
}
