<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;

use Laravel\Nova\Http\Requests\NovaRequest;

class Sealed extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\Sealed::class;


    public static $globallySearchable = false;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'code';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id',
        'code'
    ];

    public static $group = 'Compagne';

    /**
     * Get the displayable label of the resource.
     *
     * @return string
     */
    public static function label()
    {
        return 'Scellés';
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
            ID::make('ID', 'id')->sortable(),

            Text::make('Code', 'code')
                ->sortable()
                ->rules('nullable', 'max:255'),

            Text::make('Statut', 'statut')
                ->sortable()
                ->rules('nullable', 'max:255'),

            Text::make('Créé le', 'created_at')
                ->sortable()
                ->nullable()
                ->displayUsing(function ($createdAt) {
                    return $createdAt ? \Carbon\Carbon::parse($createdAt)->format('d/m/Y H:i:s') : '';
                }),

            Text::make('Mis à jour le', 'updated_at')
                ->sortable()
                ->nullable()
                ->displayUsing(function ($updatedAt) {
                    return $updatedAt ? \Carbon\Carbon::parse($updatedAt)->format('d/m/Y H:i:s') : '';
                }),

            Text::make('Activités', function () {
                $url = route('backend.sealed.activities', ['sealedId' => $this->id]);
                return '<a href="' . $url . '" class="no-underline dim font-bold" style="color: #3b82f6;">
                            Voir les activités →
                        </a>';
            })->asHtml()->onlyOnDetail(),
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
            new Filters\SealedWithDuplicateCodes,
            new Filters\SealedUsageFilter,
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
