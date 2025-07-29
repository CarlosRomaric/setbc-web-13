<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Fields\BelongsToMany;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\Text;
use Carbon\Carbon;
use Laravel\Nova\Http\Requests\NovaRequest;
use Setbc\QrCode\QrCode;

class Farmer extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\Farmer::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'fullName';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'identifier',
        'firstname',
        'lastname',
        'phone',
    ];

    public static function label()
    {
        return 'Producteurs'; // Set your custom display name here
    }

    /**
     * Get the fields displayed by the resource.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */

    public function title()
    {
        return $this->firstname . ' ' . $this->lastname;
    }
    public function fields(Request $request)
    {
        return [
            ID::make(__('ID'), 'id')->sortable(),
            Text::make('Identifier')->sortable(),
            QrCode::make('QR')->value($this->identifier)->exceptOnForms(),
            Text::make('kyc')->displayUsing(function ($kyc) {
                switch ($kyc) {
                    case 1:
                        return "<span style='color: green;'>&#10004;</span>"; // Green check mark
                    case -1:
                        return "<span style='color: red;'>&#10008;</span>"; // Red X mark
                    case 0:
                        return "<span style='color: grey;'>&#11044;</span>"; // Grey filled circle
                    default:
                        return $kyc; // Default case to display the raw value
                }
            })->asHtml()->sortable(),
            Text::make('Matricule Fixed')->nullable(),
            Text::make('Lastname')->sortable(),

            Text::make('Firstname')->sortable(),

            Text::make('Civility')->nullable(),

            Text::make('Phone')
                ->displayUsing(function ($phoneNumber) {
                    // Check if the phone number starts with "99"
                    $color = (strpos($phoneNumber, '99') === 0) ? 'grey' : 'black';
                    return "<span style='color: {$color};'>{$phoneNumber}</span>";
                })->asHtml(),

            Text::make('Other Phone')->sortable()->nullable(),

            Text::make('Older Phone')->sortable()->nullable(),

            Text::make('Sub Prefecture')->sortable()->nullable(),

            Text::make('Birthday')
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y');
                })
                ->sortable()->nullable(),

            Text::make('Birth Place')->sortable()->nullable(),

            Text::make('Residence')->sortable()->nullable(),

            BelongsTo::make('DelegationRegional', 'delegationRegional')->sortable()->nullable(),


            BelongsTo::make('Departement', 'departementRelation'),
            BelongsToMany::make('User', 'syncUsers', 'App\Nova\User')
                ->searchable(),
            Text::make('Created At', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
                }),

            Text::make('Updated At')
                ->hideFromIndex()
                ->sortable(),
            HasMany::make('Purchase')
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
