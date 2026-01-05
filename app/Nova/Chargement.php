<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Date;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Fields\BelongsToMany;

use Carbon\Carbon;

class Chargement extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\Chargement::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'reference';

    public static $group = 'Chargements';


    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id',
        'reference'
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
            ID::make('ID', 'id')->sortable(),

            Text::make('Reference', 'reference')
                ->sortable()
                ->nullable()
                ->rules('max:255', 'nullable', 'string'),

            // Text::make('User ID', 'user_id')
            //     ->sortable()
            //     ->nullable()
            //     ->rules('max:36', 'nullable', 'string'),

            BelongsTo::make('User'),

            Text::make('Agribusiness', function () {
                return $this->user && $this->user->agribusiness
                    ? $this->user->agribusiness->name
                    : '-';
            })->sortable()->exceptOnForms(),

            Belongsto::make('Speculation'),
            BelongsTo::make('Year'),

            Text::make('Quantity', 'quantity')
                ->displayUsing(function ($value) {
                    return number_format($value, 2, ".", " ");
                })
                ->sortable()
                ->rules('required', 'numeric'),

            Text::make('Load Quantity', 'load_quantity')
                ->displayUsing(function ($value) {
                    return number_format($value, 2, ".", " ");
                })
                ->sortable()
                ->nullable()
                ->rules('nullable', 'numeric'),

            Text::make('Date', 'date')
                ->sortable()
                ->nullable()
                ->rules('nullable', 'date'),

            Select::make('Status', 'status')
                ->sortable()
                ->options([
                    'Démarré' => 'Démarré',
                    'En attente' => 'En attente',
                    'En pause' => 'En pause',
                    'Terminé' => 'Terminé',
                    // Add other possible status values here
                ])
                ->default('En attente')
                ->rules('required', 'max:50', 'string'),

            Text::make('Created At', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
                }),

            Text::make('Updated At', 'updated_at')
                ->onlyOnDetail()
                ->sortable()
                ->nullable(),

            Text::make('Type Produit', 'type_produit')
                ->sortable()
                ->nullable()
                ->rules('max:255', 'nullable', 'string'),

            BelongsTo::make('certification'),

            Text::make('End Chargement', 'end_chargement')
                ->displayUsing(function ($value) {
                    return Carbon::parse($value)->format('d/m/Y H:i:s');
                })
                ->sortable()
                ->nullable(),

            Text::make('Total Weight', function () {
                $total = $this->chargementItems->sum('weight');
                return number_format($total, 2, ".", " ") . ' kg';
            })->onlyOnDetail(),

            Text::make('Duplicate Sealeds', function () {
                $codes = $this->chargementItems->pluck('code');
                $duplicates = $codes->duplicates();

                if ($duplicates->isEmpty()) {
                    return '<span style="color: green;">✓ No duplicates</span>';
                }

                return '<span style="color: red;">⚠ ' . $duplicates->count() . ' duplicate(s): ' . $duplicates->unique()->implode(', ') . '</span>';
            })->asHtml()->onlyOnDetail(),

            HasMany::make('ChargementItems'),

            BelongsToMany::make('Storages', 'storages', Storage::class)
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
        return [
            new \App\Nova\Filters\ChargementStatusFilter,
        ];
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
