<?php

namespace App\Nova\Lenses;

use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Http\Requests\LensRequest;
use Laravel\Nova\Lenses\Lens;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Purchase;

class AgribusinessFarmersStatistics extends Lens
{
    /**
     * The displayable name of the lens.
     *
     * @var string
     */
    public $name = 'Farmers Statistics';

    /**
     * Get the query builder / paginator for the lens.
     *
     * @param  \Laravel\Nova\Http\Requests\LensRequest  $request
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return mixed
     */
    public static function query(LensRequest $request, $query)
    {
        $agribusinessId = $request->resourceId;
        
        return $request->withOrdering($request->withFilters(
            Purchase::query()
                ->select(
                    'farmers.id',
                    'farmers.identifier',
                    'farmers.firstname',
                    'farmers.lastname',
                    'farmers.phone',
                    DB::raw('COUNT(DISTINCT purchases.id) as purchase_count'),
                    DB::raw('SUM(purchases.amount_push) as total_amount'),
                    DB::raw('MAX(purchases.created_at) as last_purchase_date')
                )
                ->join('farmers', 'purchases.farmer_id', '=', 'farmers.id')
                ->join('users', 'purchases.user_id', '=', 'users.id')
                ->where('users.agribusiness_id', $agribusinessId)
                ->where('users.type', 'DELEGUE')
                ->groupBy('farmers.id', 'farmers.identifier', 'farmers.firstname', 'farmers.lastname', 'farmers.phone')
        ));
    }

    /**
     * Get the fields available to the lens.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function fields(Request $request)
    {
        return [
            ID::make('ID', 'id')->hideFromIndex(),
            
            Text::make('Identifier', 'identifier')->sortable(),
            
            Text::make('Name', function () {
                return trim($this->firstname . ' ' . $this->lastname);
            })->sortable(),
            
            Text::make('Phone', 'phone')->sortable(),
            
            Number::make('Purchases', 'purchase_count')
                ->sortable()
                ->displayUsing(function ($value) {
                    return number_format($value);
                }),
                
            Number::make('Total Amount', 'total_amount')
                ->sortable()
                ->displayUsing(function ($value) {
                    return number_format($value, 0, ',', ' ') . ' XOF';
                }),
                
            Text::make('Last Purchase', 'last_purchase_date')
                ->sortable()
                ->displayUsing(function ($value) {
                    return $value ? \Carbon\Carbon::parse($value)->format('d/m/Y H:i') : '-';
                }),
        ];
    }

    /**
     * Get the filters available for the lens.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function filters(Request $request)
    {
        return [];
    }

    /**
     * Get the actions available on the lens.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function actions(Request $request)
    {
        return [
            new \App\Nova\Actions\ExportFarmersToCsv,
        ];
    }

    /**
     * Get the URI key for the lens.
     *
     * @return string
     */
    public function uriKey()
    {
        return 'agribusiness-farmers-statistics';
    }
}
