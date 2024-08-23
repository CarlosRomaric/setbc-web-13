<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\HasMany;

use App\Nova\Actions\ZipFarmers;

use Laravel\Nova\Http\Requests\NovaRequest;

class DelegationRegional extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\Delegation::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'delegation_name';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id','delegation_name'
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
            ID::make(__('ID'), 'id')->sortable(),

            Text::make(__('Identifier'), 'identifier')
                ->sortable()
                ->rules('required', 'max:255'),

            Text::make(__('Delegation Name'), 'delegation_name')
                ->sortable()
                ->rules('required', 'max:255'),

            Text::make(__('Manager Firstname'), 'manager_firstname')
                ->sortable()
                ->rules('required', 'max:255'),

            Text::make(__('Manager Lastname'), 'manager_lastname')
                ->sortable()
                ->rules('required', 'max:255'),

            Text::make(__('Manager Phone 2'), 'manager_phone_2')
                ->sortable()
                ->rules('required', 'max:255'),

            Text::make(__('Manager Email'), 'manager_email')
                ->sortable()
                ->rules('required', 'max:255'),

            Text::make(__('Manager Name'), 'manager_name')
                ->sortable()
                ->rules('nullable', 'max:255'),

            Text::make(__('Matricule'), 'matricule')
                ->sortable()
                ->rules('required', 'max:255'),

            Text::make(__('City'), 'city')
                ->sortable()
                ->rules('required', 'max:255'),

            Text::make(__('Manager Phone'), 'manager_phone')
                ->sortable()
                ->rules('required', 'max:255'),
            HasMany::make('Agribusiness'),
            HasMany::make('Users'),
            HasMany::make('Departements'),
            HasMany::make('Farmers')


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
        return [
            new ZipFarmers
        ];
    }
}
