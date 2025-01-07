<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\File;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\Textarea;



use Laravel\Nova\Http\Requests\NovaRequest;

class Reclamation extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\Reclamation::class;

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
        'reference',
        'transaction_date',
        'delegue',
        'producteur',
        'montant',
        'poids',
        'nom_prenoms',
        'description',
        'purchase_id',
        'user_id',
        'year_id',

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
            ID::make()->sortable(),

            Text::make('Reference', 'reference')
                ->sortable()
                ->rules('required', 'max:255'),

            DateTime::make('Transaction Date', 'transaction_date')
                ->rules('required', 'date'),

            Text::make('Delegue', 'delegue')
                ->sortable()
                ->rules('required', 'max:255'),

            Text::make('Producteur', 'producteur')
                ->sortable()
                ->rules('required', 'max:255'),

            Number::make('Montant', 'montant')
                ->sortable()
                ->rules('required', 'min:0'),

            Number::make('Poids', 'poids')
                ->rules('required', 'min:0'),

            Text::make('Nom & Prenoms', 'nom_prenoms')
                ->rules('nullable', 'max:255'),

            Text::make('Email', 'email')
                ->rules('nullable', 'email', 'max:255'),

            Text::make('Contact', 'contact')
                ->rules('nullable', 'max:255'),

            Text::make('Type Reclamation', 'type_reclamation')
                ->rules('required', 'max:255'),

            File::make('Piece Jointe', 'piece_jointe')
                ->rules('nullable'),

            Textarea::make('Description', 'description')
                ->rules('nullable'),

            Text::make('Purchase ID', 'purchase_id')
                ->rules('nullable', 'max:255'),

            Text::make('User ID', 'user_id')
                ->rules('nullable', 'max:255'),

            Text::make('Year ID', 'year_id')
                ->rules('required', 'max:255'),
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
