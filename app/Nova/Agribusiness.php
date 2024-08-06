<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Http\Requests\NovaRequest;
use Carbon\Carbon;

class Agribusiness extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\Agribusiness::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'name';

    public static function label()
    {
        return 'Cooperatives'; // Set your custom display name here
    }

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id', 'name', 'sigle', 'reference', 'email','phone'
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
            ID::make('id'),

            Text::make('reference')->sortable(),

            Text::make('Name')->sortable(),

            Text::make('Sigle')->sortable(),

            Text::make('Address')->sortable(),

            Text::make('Email')->sortable(),

            Text::make('Created Year')->sortable(),

            Number::make('SMS Amount')->sortable(),

            // BelongsTo::make('Delegation', 'delegation', Delegation::class)->sortable(),

            Text::make('Departement')->sortable(),

            Text::make('City')->sortable(),

            Text::make('Phone')->sortable(),

            Text::make('Manager')->sortable(),

            Text::make('Pos ID')->sortable(),

            Number::make('Status')->sortable(),

            BelongsTo::make('DelegationRegional','delegation'),

            Text::make('Created At', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
                }),
            Text::make('Updated At')
                ->hideFromIndex()
                ->sortable(),
            HasMany::make('Users'),
            HasMany::make('Storages'),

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
