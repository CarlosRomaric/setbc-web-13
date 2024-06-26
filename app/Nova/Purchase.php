<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\HasMany;
use App\Nova\Filters\PurchaseDate;
use Laravel\Nova\Http\Requests\NovaRequest;
use Carbon\Carbon;
use App\Nova\Metrics\NewPurchases;
use App\Nova\Metrics\PurchaseSum;
use App\Nova\Filters\UnpaidPurchases;
use App\Nova\Actions\FailedPendingPaiement;

class Purchase extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\Purchase::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'id';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id','reference','amount_push'
    ];

    public static $group = 'Achats';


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

            Text::make('Reference')->sortable(),

            BelongsTo::make('Farmer', 'farmer', 'App\Nova\Farmer')->searchable()->sortable(),
    
            BelongsTo::make('User', 'user', 'App\Nova\User')->searchable()->sortable(),
    
            Text::make('Amount Push')
            ->displayUsing(function($value){
                return number_format($value,2,"."," ");
            })
            ->sortable(),

            Text::make('Cash Amount','cash_amount')
            ->displayUsing(function($value){
                return number_format($value,2,"."," ");
            })
            ->sortable(),
    
            Text::make('Latitude')->nullable()->hideFromIndex(),
    
            Text::make('Longitude')->nullable()->hideFromIndex(),
    
            Text::make('Origin')->sortable()->default('ONLINE'),
    
            Text::make('Type')->nullable(),
    
            BelongsTo::make('Year', 'year', 'App\Nova\Year')->sortable()->nullable(),
    
            Text::make('Reference Synchro')->nullable()->hideFromIndex(),
    
            Text::make('Status')->nullable(),
    
            Text::make('Certifications')->nullable(),
    
            Text::make('Created At', 'created_at')
            ->sortable()
            ->displayUsing(function ($createdAt) {
                return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
            }),
                
            Text::make('Updated At')->sortable()->hideFromIndex(),
            HasMany::make('PurchaseItems'),
            HasMany::make('PaiementFaileds')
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
        return [
            new NewPurchases(),
            new PurchaseSum()

        ];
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
            new PurchaseDate,
            new UnpaidPurchases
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
        return [
            new FailedPendingPaiement
        ];
    }
}
