<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\HasMany;

use Laravel\Nova\Http\Requests\NovaRequest;

class Storage extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\Storage::class;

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
        'name',
        'town'
    ];

    /**
     * Get the displayable label of the resource.
     *
     * @return string
     */
    public static function label()
    {
        return 'Magasins';
    }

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

            /**
             * ⚠️ « searchable() » N'EST PAS UN CONFORT : sans lui, ce champ peut
             * effacer la coopérative du magasin en silence. La liste déroulante
             * charge les 2 776 coopératives AVANT de retenir celle du magasin ; un
             * enregistrement envoyé avant la fin de ce chargement part vide, et
             * « nullable() » l'accepte. C'est le défaut qui a détaché 23 comptes
             * utilisateur — explication complète sur le champ « Agribusiness »
             * de App\Nova\User.
             */
            BelongsTo::make('Coopérative', 'agribusiness', \App\Nova\Agribusiness::class)
                ->sortable()
                ->nullable()
                ->searchable()
                ->rules('nullable'),

            Text::make('Nom', 'name')
                ->sortable()
                ->rules('required', 'max:255'),

            Text::make('Description', 'description')
                ->sortable()
                ->nullable()
                ->rules('nullable'),

            Text::make('Ville', 'town')
                ->sortable()
                ->rules('required', 'max:255'),

            Text::make('Créé le', 'created_at')
                ->sortable()
                ->nullable()
                ->displayUsing(function ($createdAt) {
                    return $createdAt ? \Carbon\Carbon::parse($createdAt)->format('d/m/Y H:i:s') : '';
                }),

            Text::make('Mis à jour le', 'updated_at')
                ->sortable()
                ->nullable()
                ->hideFromIndex()
                ->displayUsing(function ($updatedAt) {
                    return $updatedAt ? \Carbon\Carbon::parse($updatedAt)->format('d/m/Y H:i:s') : '';
                }),
            HasMany::make('Chargements')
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
