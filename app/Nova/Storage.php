<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
             * acheteur (`buyer_id`). Ce sont des orphelins, créés par CreateStorage
             * quand l'auteur n'est ni administrateur de coopérative ni acheteur.
             * Conséquence voulue : ouvrir l'un d'eux dans Nova oblige à lui choisir
             * une coopérative avant de l'enregistrer.
             *
             * ⚠️ L'EXCEPTION : LE MAGASIN D'UN ACHETEUR. Un magasin appartient à une
             * coopérative OU à un acheteur, jamais aux deux (voir StorageFactory et
             * CreateStorage, qui pose `buyer_id` pour un administrateur acheteur).
             * Exiger une coopérative sur un magasin d'acheteur le rendrait
             * impossible à enregistrer dans Nova — ou le forcerait à avoir deux
             * propriétaires. D'où « nullable() » + une règle conditionnelle plutôt
             * qu'un « required » sec : la coopérative est exigée SAUF si le magasin
             * appartient déjà à un acheteur. Nova n'affiche pas `buyer_id` dans ce
             * formulaire : on lit donc la valeur ENREGISTRÉE (`$this->resource`, un
             * modèle vide à la création).
             */
            BelongsTo::make('Coopérative', 'agribusiness', \App\Nova\Agribusiness::class)
                ->sortable()
                ->nullable()
                ->searchable()
                ->rules([
                    // Entre crochets : voir le champ « Agribusiness » de App\Nova\User
                    // — un RequiredIf passé seul à ->rules() n'est jamais appliqué.
                    Rule::requiredIf(fn () => empty($this->resource->buyer_id)),
                ]),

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
