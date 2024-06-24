<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\HasMany;

use Laravel\Nova\Http\Requests\NovaRequest;
use Carbon\Carbon;

class Year extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\Year::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'name';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id',
    ];

    public static $group = 'Compagne';


    /**
     * Get the fields displayed by the resource.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function fields(Request $request)
    {
        return [
            ID::make()->sortable(),

            Text::make('Type')->sortable(),

            Text::make('Name')->nullable(),

            Number::make('Price')
                ->displayUsing(function($value){
                    return number_format($value,2,"."," ");
                })
                ->sortable()
                ->step('0.01'),

            Number::make('Tare')
                ->sortable(),

            Number::make('Push Percent')->nullable(),

            Text::make('Year')->sortable(),

            Text::make('Month Start At')->sortable(),

            Text::make('Year Start At')->sortable(),

            Text::make('Month End At')->sortable(),

            Text::make('Year End At')->sortable(),

            Number::make('Yield')
                ->displayUsing(function($value){
                    return number_format($value,2,"."," ");
                })
                ->sortable()
                ->step('0.01'),

            Number::make('Min Weight')
                ->displayUsing(function($value){
                    return number_format($value,2,"."," ");
                })
                ->sortable()
                ->step('0.01'),

            Number::make('Max Weight')->sortable()->step('0.01'),

            Number::make('State')->sortable(),

            Text::make('Speculation Id')->sortable(),

            Text::make('Code CCC')->nullable(),

            Text::make('Created At', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
            }),
            
            Text::make('Updated At')->sortable(),

            Number::make('Tolerance Min Chargement')
                ->displayUsing(function($value){
                    return number_format($value,2,"."," ");
                })
                ->sortable(),

            Number::make('Tolerance Max Chargement')
                ->displayUsing(function($value){
                    return number_format($value,2,"."," ");
                })
                ->sortable(),

            Text::make('CCC Id')->nullable(),
            HasMany::make("Purchases")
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
        return [];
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
}
