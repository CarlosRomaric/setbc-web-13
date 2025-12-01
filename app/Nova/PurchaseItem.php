<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\BelongsTo;

use Laravel\Nova\Http\Requests\NovaRequest;
use Carbon\Carbon;
use Setbc\QrCode\QrCode;

class PurchaseItem extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\PurchaseItem::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'code';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'code',
    ];

    public static $group = 'Achats';

    /**
     * The relationships that should be eager loaded on index queries.
     *
     * @var array
     */
    public static $with = ['purchase', 'sealed.chargementItem'];


    /**
     * Get the fields displayed by the resource.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function fields(Request $request)
    {
        return [
            ID::make(__('ID'), 'id')->sortable(),
        
            BelongsTo::make('Purchase', 'purchase', 'App\Nova\Purchase')
                ->sortable()
                ->searchable()
                ->withoutTrashed(),

            Text::make('Code')->sortable(),

            QrCode::make('QR')
                ->value($this->code)
                ->exceptOnForms(),

            BelongsTo::make('Sealed', 'sealed', 'App\Nova\Sealed')
                ->nullable()
                ->onlyOnDetail(),

            Text::make('Chargement Item', function() {
                if ($this->sealed && $this->sealed->chargementItem) {
                    return 'ID: ' . $this->sealed->chargementItem->id;
                }
                return '-';
            })->onlyOnDetail(),

            Text::make('Chargement Status', function() {
                // Use eager loaded relationship - no additional query
                if ($this->sealed && $this->sealed->chargementItem) {
                    return '✓ Chargé';
                }
                return '✗ Non chargé';
            })->onlyOnIndex()->sortable(),

            Number::make('Weight')
            ->displayUsing(function($value){
                return number_format($value,2,"."," ");
            })
            ->sortable()->step('0.01'),
    
            Number::make('Amount')
            ->displayUsing(function($value){
                return number_format($value,2,"."," ");
            })
            ->sortable()->step('0.01'),
    
            Text::make('Created At', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
            }),
            
            Text::make('Updated At')
            ->hideFromIndex()
            ->sortable(),
        ];
    }

    /**
     * Get the cards available for the request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function cards(Request $request)
    {
        return [];
    }

    /**
     * Get the filters available for the resource.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function filters(Request $request)
    {
        return [
            new Filters\WeightGreaterThanOrEqual,
        ];
    }

    /**
     * Get the lenses available for the resource.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function lenses(Request $request)
    {
        return [];
    }

    /**
     * Get the actions available for the resource.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function actions(Request $request)
    {
        return [];
    }

    /**
     * Build a "relatable" query for the given resource.
     *
     * This method may be used to eager load related resources.
     *
     * @param  \Laravel\Nova\Http\Requests\NovaRequest  $request
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public static function relatablePurchases(NovaRequest $request, $query)
    {
        // Limit the query to prevent loading too many records
        // This helps prevent memory exhaustion when loading the dropdown
        return $query->limit(1000);
    }
}
