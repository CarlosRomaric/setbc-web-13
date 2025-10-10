<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\Textarea;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Fields\Badge;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Http\Requests\NovaRequest;
use Carbon\Carbon;

class SupportTicket extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\SupportTicket::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'ticket_number';

    /**
     * The group associated with the resource.
     *
     * @var string
     */
    public static $group = 'Support';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id',
        'ticket_number',
        'phone_number',
        'cooperative',
        'matricule',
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
            ID::make(__('ID'), 'id')->sortable()->hideFromIndex(),

            Text::make('Ticket Number', 'ticket_number')
                ->sortable()
                ->readonly()
                ->exceptOnForms(),

            Badge::make('Status')->map([
                'pending' => 'warning',
                'done' => 'success',
            ])->sortable(),

            Select::make('Call Type', 'call_type')
                ->options([
                    'incoming' => 'Incoming',
                    'outgoing' => 'Outgoing',
                    'missed' => 'Missed',
                ])
                ->displayUsingLabels()
                ->sortable()
                ->rules('required'),

            Text::make('Phone Number', 'phone_number')
                ->sortable()
                ->rules('required', 'string', 'max:255'),

            BelongsTo::make('Support User', 'supportUser', 'App\Nova\User')
                ->nullable()
                ->searchable()
                ->withSubtitles(),

            DateTime::make('Call Time', 'call_time')
                ->sortable()
                ->rules('required')
                ->displayUsing(function ($value) {
                    return $value ? Carbon::parse($value)->format('d/m/Y H:i:s') : '-';
                }),

            Number::make('Duration (sec)', 'call_duration')
                ->sortable()
                ->nullable()
                ->hideFromIndex()
                ->help('Call duration in seconds'),

            DateTime::make('Synced At', 'synced_at')
                ->nullable()
                ->hideFromIndex()
                ->displayUsing(function ($value) {
                    return $value ? Carbon::parse($value)->format('d/m/Y H:i:s') : '-';
                }),

            Text::make('Fonction Appelant', 'fonction_appelant')
                ->nullable()
                ->hideFromIndex(),

            Text::make('Cooperative', 'cooperative')
                ->sortable()
                ->nullable(),

            Text::make('Matricule', 'matricule')
                ->sortable()
                ->nullable(),

            Text::make('Délégation Régionale', 'delegation_regionale')
                ->nullable()
                ->hideFromIndex(),

            Text::make('Localité', 'localite')
                ->nullable()
                ->hideFromIndex(),

            Text::make('Domaine Résolution', 'domaine_resolution')
                ->nullable()
                ->hideFromIndex(),

            Text::make('Canal Contact', 'canal_contact')
                ->nullable()
                ->hideFromIndex(),

            Textarea::make('Motif Appel', 'motif_appel')
                ->nullable()
                ->hideFromIndex()
                ->alwaysShow(),

            Textarea::make('Notes', 'notes')
                ->nullable()
                ->hideFromIndex()
                ->alwaysShow(),

            Select::make('Status')
                ->options([
                    'pending' => 'Pending',
                    'done' => 'Done',
                ])
                ->displayUsingLabels()
                ->rules('required')
                ->default('pending'),

            HasMany::make('Attachments', 'attachments', 'App\Nova\TicketAttachment'),

            DateTime::make('Created At', 'created_at')
                ->sortable()
                ->exceptOnForms()
                ->displayUsing(function ($value) {
                    return $value ? Carbon::parse($value)->format('d/m/Y H:i:s') : '-';
                }),

            DateTime::make('Updated At', 'updated_at')
                ->onlyOnDetail()
                ->displayUsing(function ($value) {
                    return $value ? Carbon::parse($value)->format('d/m/Y H:i:s') : '-';
                }),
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
