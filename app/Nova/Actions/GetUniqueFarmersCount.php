<?php

namespace App\Nova\Actions;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Fields\Date;
use Laravel\Nova\Fields\Text;
use App\Models\Purchase;
use Carbon\Carbon;

class GetUniqueFarmersCount extends Action
{
    use InteractsWithQueue, Queueable;

    /**
     * The displayable name of the action.
     *
     * @var string
     */
    public $name = 'Get Unique Farmers Count';

    /**
     * Perform the action on the given models.
     *
     * @param  \Laravel\Nova\Fields\ActionFields  $fields
     * @param  \Illuminate\Support\Collection  $models
     * @return mixed
     */
    public function handle(ActionFields $fields, Collection $models)
    {
        $agribusiness = $models->first();
        
        $startDate = $fields->start_date ? Carbon::parse($fields->start_date)->startOfDay() : null;
        $endDate = $fields->end_date ? Carbon::parse($fields->end_date)->endOfDay() : null;

        // Build the query to get unique farmers through purchases
        $query = Purchase::query()
            ->select('farmer_id')
            ->distinct()
            ->whereHas('user', function ($q) use ($agribusiness) {
                $q->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
            });

        // Apply date filters if provided
        if ($startDate) {
            $query->where('created_at', '>=', $startDate);
        }

        if ($endDate) {
            $query->where('created_at', '<=', $endDate);
        }

        // Get the count of unique farmers
        $uniqueFarmersCount = $query->count();

        // Get additional statistics
        $purchasesQuery = Purchase::query()
            ->whereHas('user', function ($q) use ($agribusiness) {
                $q->where('agribusiness_id', $agribusiness->id)
                  ->where('type', 'DELEGUE');
            });

        if ($startDate) {
            $purchasesQuery->where('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $purchasesQuery->where('created_at', '<=', $endDate);
        }

        $totalPurchases = $purchasesQuery->count();
        $totalAmount = $purchasesQuery->sum('amount_push');
        
        // Active delegates count
        $activeDelegatesCount = $agribusiness->users()
            ->where('type', 'DELEGUE')
            ->count();

        // Format results
        $dateRange = '';
        if ($startDate || $endDate) {
            $dateRange = ' for period: ';
            if ($startDate) $dateRange .= $startDate->format('Y-m-d');
            if ($startDate && $endDate) $dateRange .= ' to ';
            if ($endDate) $dateRange .= $endDate->format('Y-m-d');
        }

        // Prepare statistics data
        $statistics = [
            'agribusiness' => [
                'name' => $agribusiness->name,
                'reference' => $agribusiness->reference,
            ],
            'period' => $dateRange ?: 'All time',
            'statistics' => [
                'unique_farmers' => $uniqueFarmersCount,
                'total_purchases' => $totalPurchases,
                'total_amount' => number_format($totalAmount, 0, ',', ' ') . ' XOF',
                'total_amount_raw' => $totalAmount,
                'active_delegates' => $activeDelegatesCount,
            ],
            'generated_at' => now()->format('Y-m-d H:i:s'),
        ];
        
        if ($totalPurchases > 0 && $uniqueFarmersCount > 0) {
            $avgPurchasesPerFarmer = round($totalPurchases / $uniqueFarmersCount, 2);
            $statistics['statistics']['average_purchases_per_farmer'] = $avgPurchasesPerFarmer;
        }

        // Display using dd()
        dd($statistics);
    }

    /**
     * Get the fields available on the action.
     *
     * @return array
     */
    public function fields()
    {
        return [
            Date::make('Start Date')
                ->help('Optional: Filter purchases from this date'),
                
            Date::make('End Date')
                ->help('Optional: Filter purchases until this date'),
        ];
    }
}
