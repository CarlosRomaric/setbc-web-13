<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\BelongsTo;
use App\Nova\Filters\RechargementByType;
use App\Nova\Filters\RechargementStatusFilter;
use App\Nova\Metrics\NewRechargement;
use App\Nova\Metrics\SumRechargement;
use App\Nova\Actions\ReplayRechargement;
use Laravel\Nova\Http\Requests\NovaRequest;
use Carbon\Carbon;

class Rechargement extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\Rechargement::class;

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
        'id',
    ];

    /**
     * Get the fields displayed by the resource.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function fields(Request $request)
    {
        return [
            ID::make('ID', 'id')->sortable(),
    
            Text::make('Reference', 'reference')
                ->nullable()
                ->sortable(),

            BelongsTo::make('User'),
    
            Text::make('Autor', 'autor')
                ->sortable(),
    
            Text::make('Date', 'date')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y');
                }),
                
    
            Text::make('Title', 'title')
                ->sortable(),
    
            Number::make('Amount', 'amount')
                ->displayUsing(function($value){
                    return number_format($value,2,"."," ");
                })
                ->sortable(),
    
            Number::make('Supply Amount', 'supply_amount')
                ->displayUsing(function($value){
                    return number_format($value,2,"."," ");
                })
                ->nullable()
                ->sortable(),
    
                Text::make('PJ', 'pj')
                ->displayUsing(function ($pj) {
                    return "<span><a href='/storage/{$pj}' target='_blank'>
                                <img src='/storage/{$pj}' width='100' height='100' alt='PJ'>
                            </a></span>";
                })->asHtml(),
    
            Text::make('Status', 'status')
                // ->options([
                //     // Add your status options here
                // ])
                ->nullable()
                ->sortable(),
    
                Text::make('Created At', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
                }),
    
            Text::make('Updated At', 'updated_at')
                ->hideFromIndex()
                ->nullable()
                ->sortable(),
    
            Text::make('Type', 'type')
                ->nullable()
                ->sortable(),
    
            Text::make('Visible', 'visible')
                ->nullable()
                ->sortable(),
    
            Text::make('Locality', 'locality')
                ->nullable()
                ->sortable(),
    
            Text::make('Delegation ID', 'delegation_id')
                ->nullable()
                ->sortable(),
    
            Text::make('Bank', 'bank')
                ->nullable()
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
        return [
            new NewRechargement(),
            new SumRechargement()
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
            new RechargementByType(),
            new RechargementStatusFilter()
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
            new ReplayRechargement
        ];
    }
}
