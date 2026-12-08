<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Textarea;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\Badge;
use App\Nova\Filters\PaiementFailedEtatFilter;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\BelongsTo;
use Carbon\Carbon;
use Laravel\Nova\Http\Requests\NovaRequest;
use App\Nova\Metrics\PaiementFailed as PFM;

class PaiementFailed extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\PaiementFailed::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'id';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id','reference','sender','receiver'
    ];

    public static $group = 'Achats';

    public static function label()
    {
        return 'Paiements en attente'; // Set your custom display name here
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
    
            Text::make('POS ID', 'pos_id')
                ->sortable()
                ->nullable()
                ->rules('max:20', 'nullable', 'string'),
            
            BelongsTo::make('user')->searchable(),

    
            // Text::make('Sender', 'sender')
            //     ->sortable()
            //     ->rules('required', 'max:15', 'string'),
            
            BelongsTo::make('farmer')->searchable(),
    
            // Text::make('Receiver', 'receiver')
            //     ->sortable()
            //     ->rules('required', 'max:15', 'string'),
    
            Text::make('Amount', 'amount')
                ->displayUsing(function($value){
                    return number_format($value,2,"."," ");
                })
                ->sortable()
                ->rules('required', 'max:25', 'string'),
    
            Text::make('Type', 'type')
                ->sortable()
                ->rules('required', 'max:25', 'string'),

            BelongsTo::make('Purchase','purchase'),
                
            Text::make('Reference', 'reference')
                ->sortable()
                ->nullable()
                ->rules('max:36', 'nullable', 'string'),
    
            Text::make('Reason', 'reason')
                ->nullable()
                ->rules('nullable', 'string')
                ->hideFromIndex(),
    
    
            // Ce que l'operateur doit lire en premier : un ECHEC se relance, une
            // VERIFICATION ne se relance pas (Push n'a pas repondu, le producteur a
            // peut-etre ete paye). Le « Status » IMPAYE/PAYE brut reste en dessous.
            Badge::make('Etat', function () {
                return $this->etat();
            })->map([
                \App\Models\PaiementFailed::ETAT_ECHEC => 'danger',
                \App\Models\PaiementFailed::ETAT_VERIFICATION => 'warning',
                \App\Models\PaiementFailed::ETAT_PAYE => 'success',
            ])->labels(\App\Models\PaiementFailed::LIBELLES_ETAT),

            Select::make('Status', 'status')
                ->sortable()
                ->options([
                    'IMPAYE' => 'IMPAYE',
                    'PAYE' => 'PAYE/',

                    ])
                ->default('IMPAYE')
                ->rules('required', 'max:30', 'string'),

            Boolean::make('Vérification Push en cours', 'pending_verification')
                ->sortable()
                ->help("Le résultat du dépôt n'est pas encore connu de Push : la relance est bloquée jusqu'à la confirmation (commande push:reconcile-unknown-payments)."),

            DateTime::make('Dernière vérification Push', 'verification_checked_at')
                ->onlyOnDetail(),
    
            Text::make('Created At', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
                }),
                
    
            Text::make('Updated At', 'updated_at')
                ->onlyOnDetail()
                ->sortable(),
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
        return [
            new PFM
        ];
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
            new PaiementFailedEtatFilter,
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
