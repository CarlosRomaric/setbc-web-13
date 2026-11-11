<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\BelongsTo;
use Carbon\Carbon;

use Laravel\Nova\Http\Requests\NovaRequest;

class DepotVente extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\Depotvente::class;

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

    public static $group = 'Achats';

    /**
     * Eager load relationships to prevent N+1 queries.
     */
    public static $with = ['agribusiness', 'farmer', 'purchase'];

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

            /**
             * ⚠️ LES TROIS LIENS DU DÉPÔT-VENTE — EN RECHERCHE ET OBLIGATOIRES.
             *
             * VERROU 1 — « searchable() ». Sans lui, la liste déroulante charge
             * TOUTE la table liée (2 776 coopératives, ~305 000 achats) avant de
             * retenir la valeur actuelle ; un enregistrement envoyé avant la fin
             * part vide. Explication complète sur le champ « Agribusiness » de
             * App\Nova\User.
             *
             * VERROU 2 — plus de « nullable() ». Le mode recherche réduit la
             * fenêtre où le champ est vide, il ne la supprime pas. Sans
             * « nullable() », Nova pose lui-même « required » : un champ vide est
             * refusé au lieu d'effacer le lien. Un dépôt-vente est une dette de la
             * coopérative envers un producteur pour un achat précis : sans l'un des
             * trois, il ne veut plus rien dire. Mesuré en PROD le 28/10/2026 :
             * aucun des 9 581 dépôts-ventes n'a l'un de ces liens vide.
             */
            BelongsTo::make('Agribusiness')->searchable(),
            BelongsTo::make('Farmer')->searchable(),
            BelongsTo::make('Purchase')->searchable(),

            Text::make('Due Date', 'due_date')
                ->sortable()
                ->rules('required', 'date'),

            Text::make('Created At', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return cache()->rememberForever('created_at_' . $createdAt, function () use ($createdAt) {
                        return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
                    });
                }),

            Text::make('Updated At', 'updated_at')
                ->onlyOnDetail()
                ->sortable()
                ->nullable(),

            Text::make('Status', 'status')
                ->sortable()
                ->nullable(),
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