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
     * Get the displayable label of the resource.
     *
     * @return string
     */
    public static function label()
    {
        return 'Campagnes';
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
            ID::make()->sortable(),

            Select::make('Type')
                ->options([
                    'Petite campagne'=>'Petite campagne',
                    'Campagne principale'=>'Campagne principale'
                ])
                ->sortable(),

            Text::make('Nom', 'name')
                ->default('Campagne principale 2024 - 2025')
                ->nullable(),

            Number::make('Prix', 'price')
                ->default(3000)
                ->displayUsing(function($value){
                    return number_format($value,2,"."," ");
                })
                ->sortable()
                ->step('0.01'),

            Number::make('Tare', 'tare')
                ->default(1)
                ->sortable(),

            Number::make('Pourcentage de poussée', 'push_percent')
                ->default(10)
                ->nullable(),

            Text::make('Année', 'year')
                ->default(2024)
                ->sortable(),

            Text::make('Mois de début', 'month_start_at')
                ->default(10)
                ->sortable(),

            Text::make('Année de début', 'year_start_at')
                ->default(2024)
                ->sortable(),

            Text::make('Mois de fin', 'month_end_at')
                ->default(3)
                ->sortable(),

            Text::make('Année de fin', 'year_end_at')
                ->default(2025)
                ->sortable(),

            Number::make('Rendement', 'yield')
                ->default(999)
                ->displayUsing(function($value){
                    return number_format($value,2,"."," ");
                })
                ->sortable()
                ->step('0.01'),

            Number::make('Poids min', 'min_weight')
                ->displayUsing(function($value){
                    return number_format($value,2,"."," ");
                })
                ->default(1)
                ->sortable()
                ->step('0.01'),

            Number::make('Poids max', 'max_weight')
                ->default(1000)
                ->sortable()
                ->step('0.01'),

            Number::make('État', 'state')
                ->default(1)
                ->sortable(),

            Select::make('Spéculation', 'speculation_id')
                ->options(Speculation::all()->pluck("speculation_name","id")->toArray())
                ->sortable(),

            Text::make('Code CCC', 'code_ccc')->nullable(),

            Text::make('Créé le', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
            }),

            Text::make('Mis à jour le', 'updated_at')->sortable(),

            Number::make('Tolérance min chargement', 'tolerance_min_chargement')
                ->default(0)
                ->displayUsing(function($value){
                    return number_format($value,2,"."," ");
                })
                ->sortable(),

            Number::make('Tolérance max chargement', 'tolerance_max_chargement')
                ->default(0)
                ->displayUsing(function($value){
                    return number_format($value,2,"."," ");
                })
                ->sortable(),

            // Limite que l'application mobile ne doit pas dépasser pour cette campagne.
            // Obligatoire à la création et à la modification ; 0 = aucun paiement
            // en attente autorisé. Mêmes règles que les modales CreateYear/EditYear.
            Number::make('Limite de paiements en attente', 'pending_payments_limit')
                ->min(0)
                ->step(1)
                ->rules('required', 'integer', 'min:0')
                ->help('Obligatoire. Nombre maximum de paiements en attente pour cette campagne ; 0 = aucun paiement en attente autorisé.')
                ->sortable(),

            Text::make('ID CCC', 'ccc_id')->nullable(),
            HasMany::make("Achats", 'purchases', Purchase::class)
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
