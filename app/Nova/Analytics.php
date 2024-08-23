<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\BelongsTo;

use Laravel\Nova\Fields\Boolean;
use Setbc\Ai\Ai;
use Laravel\Nova\Http\Requests\NovaRequest;

class Analytics extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\Analytics::class;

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
        'id','name','reference'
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
            BelongsTo::make('Agribusiness','cooperative'),
            Text::make('POS ID','pos_id'),

            Text::make('Name')->sortable(),

            Text::make('Sigle')->sortable(),

            Text::make('Rechargement Bank')->hideFromIndex(),

            Text::make('Rechargement Pos')->hideFromIndex(),

            Text::make('Solde Cooperative')->hideFromIndex(),

            Text::make('Solde Delegue')->hideFromIndex(),

            Text::make('Montant Push')->hideFromIndex(),

            Text::make('Montant Espece')->hideFromIndex(),

            Text::make('Montant Total')->hideFromIndex(),

            Text::make('Paiement En Attente')->hideFromIndex(),

            Text::make('Transactions')->hideFromIndex(),

            Text::make('Offset')->hideFromIndex(),

            Boolean::make('status'),

            Text::make('difference'),

            Ai::make("AI")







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
