<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\Number;
use Carbon\Carbon;
use App\Nova\Actions\ReplayCreationDelegue;
use App\Nova\Actions\ValidateDelegue;

use Laravel\Nova\Http\Requests\NovaRequest;

class DelegueSave extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\DelegueSave::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'id';

    public static $group = 'Demande Creation';


    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'reference',
        'firstname',
        'lastname',
        'phone'
    ];

    public static function label()
    {
        return 'Demande Creation des Delegue'; // Set your custom display name here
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
            Text::make('Reference')->nullable(),
            Text::make('Lastname'),
            Text::make('Firstname'),
            Text::make('Username'),
            Text::make('Phone'),
            Text::make('Email')->nullable(),
            Text::make('Address')->nullable(),
            Text::make('Birthdate')->nullable(),
            Text::make('Birthplace')->nullable(),
            Text::make('City')->nullable(),
            Text::make('Agribusiness ID'),
            Text::make('User ID'),
            Number::make('Status')->nullable()->min(0),
            
            // Optionally, you can use Boolean field for status
            Boolean::make('Status'),

            // Timestamp fields
            Text::make('Created At', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
                }),
            
            Text::make('Updated At')->exceptOnForms(),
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
            new ReplayCreationDelegue,
            new ValidateDelegue
        ];
    }
}
