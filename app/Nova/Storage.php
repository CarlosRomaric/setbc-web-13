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
             * ============================================================================
             *  ⚠️ LA COOPÉRATIVE DU MAGASIN EST OBLIGATOIRE — DEUX VERROUS
             * ============================================================================
             *
             * 🐞 Ce champ pouvait effacer la coopérative du magasin EN SILENCE.
             * Sans « searchable() », la liste déroulante charge toutes les
             * coopératives AVANT de retenir celle du magasin ; un enregistrement
             * envoyé avant la fin part vide, et l'ancien « nullable() » l'acceptait.
             * C'est le défaut qui a détaché des comptes utilisateur — explication
             * complète sur le champ « Agribusiness » de App\Nova\User. Constaté sur
             * les magasins aussi : la seule modification de magasin jamais
             * enregistrée dans Nova (journal action_events, au 28/10/2026) avait
             * effacé sa coopérative.
             *
             * VERROU 1 — « searchable() » : seule la coopérative actuelle est
             * chargée, la fenêtre où le champ est vide devient minuscule.
             *
             * VERROU 2 — plus de « nullable() » : Nova pose alors lui-même la
             * règle « required » (voir BelongsTo::getRules), et un champ vide est
             * REFUSÉ au lieu d'être enregistré.
             *
             * ⚠️ POURQUOI ON PEUT L'EXIGER. Un magasin sans coopérative ne sert à
             * rien : le TPE, les chargements et les réceptions passent tous par la
             * coopérative. Mesuré en PROD le 28/10/2026 : les magasins sans
             * coopérative n'ont AUCUN chargement, AUCUNE réception, et aucun
             * acheteur (`buyer_id`) — le seul cas où l'absence aurait un sens. Ce
             * sont des orphelins, créés par CreateStorage quand l'auteur n'est ni
             * administrateur de coopérative ni acheteur.
             *
             * Conséquence voulue : ouvrir l'un de ces orphelins dans Nova oblige à
             * lui choisir une coopérative avant de l'enregistrer.
             */
            BelongsTo::make('Coopérative', 'agribusiness', \App\Nova\Agribusiness::class)
                ->sortable()
                ->searchable(),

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
