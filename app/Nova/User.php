<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\Gravatar;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Password;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Fields\BelongsToMany;

use App\Nova\Filters\UserType;

use Laravel\Nova\Fields\BelongsTo;
use Carbon\Carbon;

class User extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\User::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'username';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id',
        'firstname',
        'lastname',
        'reference',
        'email',
    ];

    public function title()
    {
        return $this->firstname . ' ' . $this->lastname;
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

            Text::make('Reference')->sortable()->nullable(),

            Text::make('Lastname')->sortable(),

            Text::make('Firstname')->sortable(),

            Text::make('Username')->sortable()->nullable(),

            Text::make('Username Panelys')->sortable()->nullable(),

            Text::make('Phone')->sortable(),

            Text::make('Other Phone')->sortable()->nullable(),

            Text::make('Email')->sortable()->nullable(),

            Password::make('Password')->onlyOnForms(),

            Text::make('Type')->sortable(),

            Text::make('Remember Token')->hideFromIndex()->nullable(),

            BelongsTo::make('Agribusiness', 'agribusiness', 'App\Nova\Agribusiness')->nullable(),

            BelongsTo::make('Delegation Regional', 'delegation', DelegationRegional::class)->nullable()->searchable(),

            Text::make('ID SETBC Delegue', 'idSetbcDelegue')
                ->sortable()
                ->rules('nullable', 'string', 'max:255')
                ->help('Unique identifier for SETBC delegate'),

            Text::make('Departement')->sortable()->nullable(),

            Boolean::make('Is Active'),

            Boolean::make('First Activation')->sortable(),

            Text::make('Created At', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
                }),

            // Text::make('created_at'),
            // Text::make('update_at'),
            HasMany::make('purchases'),
            HasMany::make('PaiementFailed','paiementFaileds','App\Nova\User'),
            HasMany::make('Activities', 'monitoringActivities', MonitoringActivity::class)
                ->sortable()
                ->showOnDetail(),
            BelongsToMany::make('Roles', 'roles', Role::class),
            BelongsToMany::make(Farmer::class, 'syncedFarmers', 'App\Nova\Farmer')
                ->searchable(),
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
            new UserType,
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
