<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Select;
use App\Models\Speculation;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\HasMany;

use Laravel\Nova\Http\Requests\NovaRequest;
use Carbon\Carbon;

class Year extends Resource
{
    /**
     * Override the policy for this resource
     */
    public static function policy()
    {
        return \App\Policies\YearPolicy::class;
    }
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

            Select::make('Type')
                ->options([
                    'Petite campagne'=>'Petite campagne',
                    'Campagne principale'=>'Campagne principale'
                ])
                ->sortable(),

            Text::make('Name')
                ->default('Campagne principale 2024 - 2025')
                ->nullable(),

            Number::make('Price')
                ->default(3000)
                ->displayUsing(function($value){
                    return number_format($value,2,"."," ");
                })
                ->sortable()
                ->step('0.01'),

            Number::make('Tare')
                ->default(1)
                ->sortable(),

            Number::make('Push Percent')
                ->default(10)
                ->nullable(),

            Text::make('Year')
                ->default(2024)
                ->sortable(),

            Text::make('Month Start At')
                ->default(10)
                ->sortable(),

            Text::make('Year Start At')
                ->default(2024)
                ->sortable(),

            Text::make('Month End At')
                ->default(3)
                ->sortable(),

            Text::make('Year End At')
                ->default(2025)
                ->sortable(),

            Number::make('Yield')
                ->default(999)
                ->displayUsing(function($value){
                    return number_format($value,2,"."," ");
                })
                ->sortable()
                ->step('0.01'),

            Number::make('Min Weight')
                ->displayUsing(function($value){
                    return number_format($value,2,"."," ");
                })
                ->default(1)
                ->sortable()
                ->step('0.01'),

            Number::make('Max Weight')
                ->default(1000)
                ->sortable()
                ->step('0.01'),

            Number::make('State')
                ->default(1)
                ->sortable(),

            Select::make('Speculation Id')
                ->options(Speculation::all()->pluck("speculation_name","id")->toArray())
                ->sortable(),

            Text::make('Code CCC')->nullable(),

            Text::make('Created At', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
            }),
            
            Text::make('Updated At')->sortable(),

            Number::make('Tolerance Min Chargement')
                ->default(0)
                ->displayUsing(function($value){
                    return number_format($value,2,"."," ");
                })
                ->sortable(),

            Number::make('Tolerance Max Chargement')
                ->default(0)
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
