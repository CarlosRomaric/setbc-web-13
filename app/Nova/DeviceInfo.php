<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\Badge;
use Laravel\Nova\Fields\Code;
use Laravel\Nova\Http\Requests\NovaRequest;

class DeviceInfo extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\DeviceInfo::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'device_model';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'device_model',
        'device_serial_number',
        'device_manufacturer',
        'device_system',
    ];

    /**
     * Get the displayable label of the resource.
     *
     * @return string
     */
    public static function label()
    {
        return 'Informations sur les appareils';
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

            // Relationships
            BelongsTo::make('Utilisateur', 'user', User::class)
                ->displayUsing(function ($user) {
                    return $user->lastname . ' ' . $user->firstname;
                })
                ->readonly(),

            BelongsTo::make('Coopérative', 'agribusiness', Agribusiness::class)
                ->displayUsing(function ($agribusiness) {
                    return $agribusiness->name;
                })
                ->readonly(),

            BelongsTo::make('Délégation', 'delegation', DelegationRegional::class)
                ->displayUsing(function ($delegation) {
                    return $delegation->name;
                })
                ->readonly(),

            // Device Information
            Text::make('Modèle', 'device_model')
                ->sortable()
                ->readonly(),

            Text::make('Numéro de série', 'device_serial_number')
                ->hideFromIndex()
                ->readonly(),

            Text::make('Système', 'device_system')
                ->hideFromIndex()
                ->readonly(),

            Text::make('Fabricant', 'device_manufacturer')
                ->sortable()
                ->readonly(),

            // Location
            Number::make('Latitude', 'device_location_lat')
                ->step(0.00000001)
                ->hideFromIndex()
                ->readonly(),

            Number::make('Longitude', 'device_location_long')
                ->step(0.00000001)
                ->hideFromIndex()
                ->readonly(),

            Number::make('Précision (m)', 'location_precision')
                ->hideFromIndex()
                ->readonly(),

            // Time Information
            DateTime::make('Date/Heure appareil', 'device_date_time')
                ->hideFromIndex()
                ->readonly(),

            Text::make('Fuseau horaire', 'device_time_zone')
                ->hideFromIndex()
                ->readonly(),

            // System Status
            Badge::make('Batterie (%)', 'device_battery_level')
                ->map([
                    'Critique' => 'danger',
                    'Faible' => 'warning',
                    'Normal' => 'success',
                ])
                ->displayUsing(function ($value) {
                    if ($value <= 15) return 'Critique';
                    if ($value <= 30) return 'Faible';
                    return 'Normal';
                })
                ->sortable(),

            Text::make('Type de connexion', 'device_connextion_type')
                ->hideFromIndex()
                ->readonly(),

            Number::make('Puissance signal (dBm)', 'device_signal_power')
                ->hideFromIndex()
                ->readonly(),

            Text::make('Opérateurs', 'device_operators')
                ->hideFromIndex()
                ->readonly(),

            // Storage
            Number::make('Stockage disponible (GB)', 'device_available_storage')
                ->displayUsing(function ($value) {
                    return $value ? round($value / 1024 / 1024 / 1024, 2) . ' GB' : null;
                })
                ->hideFromIndex()
                ->readonly(),

            Number::make('Stockage total (GB)', 'device_total_storage')
                ->displayUsing(function ($value) {
                    return $value ? round($value / 1024 / 1024 / 1024, 2) . ' GB' : null;
                })
                ->hideFromIndex()
                ->readonly(),

            // Phone Numbers (JSON)
            Code::make('Numéros de téléphone', 'device_phone_numbers')
                ->json()
                ->hideFromIndex()
                ->readonly(),

            DateTime::make('Collecté le', 'created_at')
                ->onlyOnDetail()
                ->readonly(),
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
