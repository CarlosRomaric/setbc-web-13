<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Http\Requests\NovaRequest;
use Carbon\Carbon;
use App\Nova\Actions\ReplayCreationCooperative;
use App\Nova\Actions\ValidateCooperative;
use Laravel\Nova\Fields\DateTime;

class AgribusinessSign extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\AgribusinessSign::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'matricule';


    public static $group = 'Demande Creation';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'name',
        'matricule',
        'sigle',
        'phone'
    ];


    public static function label()
    {
        return 'Demande Creation des Cooperatives'; // Set your custom display name here
    }

    /**
     * Get the fields displayed by the resource.
    
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function fields(Request $request)
    {
        return [
            ID::make(__('ID'), 'id')->sortable(),
            Text::make('Matricule'),
            Text::make('Name'),
            Text::make('Sigle')->nullable(),
            Text::make('Delegation ID'),
            Text::make('Departement'),
            Text::make('Manager Firstname','managerfistname')->nullable(),
            Text::make('Manager Lastname','managerlastname')->nullable(),
            Text::make('Phone'),
            Text::make('Address'),
            Text::make('Area'),
            Text::make('City')->nullable(),
            Text::make('Email'),
            Text::make('Photo Commercial Register')->nullable()->hideFromIndex(),
            Text::make('Photo DFE')->nullable()->hideFromIndex(),
            Text::make('Delegue Number')->nullable(),
            Text::make('Choice Bank')->nullable(),
            Text::make('Picture Front Identity Document Manager')->nullable()->hideFromIndex(),
            Text::make('Picture Back Identity Document Manager')->nullable()->hideFromIndex(),
            Text::make('Portrait Photo Manager')->nullable()->hideFromIndex(),
            Text::make('Delegue Lastname','deleguelastname')->nullable()->hideFromIndex(),
            Text::make('Delegue Firstname','deleguefirstname')->nullable()->hideFromIndex(),
            Text::make('Delegue Contact','deleguecontact')->nullable()->hideFromIndex(),
            Text::make('Delegue Email','delegueemail')->nullable()->hideFromIndex(),
            Text::make('Delegue City','deleguecity')->nullable()->hideFromIndex(),
            Text::make('Delegue Birthdate','deleguebirthdate')->nullable()->hideFromIndex(),
            Text::make('Delegue Birthplace','deleguebirthplace')->nullable()->hideFromIndex(),
            Text::make('Picture Front Identity Document Focal Point')->nullable()->hideFromIndex(),
            Text::make('Picture Back Identity Document Focal Point')->nullable()->hideFromIndex(),
            Text::make('Sections Number')->nullable(),
            Text::make('Producers Number')->nullable(),
            Text::make('Producers File')->nullable(),
            Text::make('Sous Prefecture')->nullable(),
            Text::make('Type Piece Gerant')->nullable(),
            Text::make('Type Piece Delegue')->nullable(),
            Text::make('Name PCA')->nullable(),
            Text::make('Firstname PCA')->nullable(),
            Text::make('Email PCA')->nullable(),
            Text::make('Phone PCA')->nullable(),
            Text::make('Certification ID')->nullable()->hideFromIndex(),
            Text::make('Picture Front Identity Document PCA')->nullable()->hideFromIndex(),
            Text::make('Picture Back Identity Document PCA')->nullable()->hideFromIndex(),
            /*
             * D'où vient cette demande.
             *
             * « CCC » signale un dossier recopié du référentiel du Conseil : le
             * nom et les prénoms du PCA y sont DÉDUITS d'un champ unique, et son
             * adresse email est FABRIQUÉE (le Conseil n'en détient aucune) — elle
             * ne reçoit rien et doit être corrigée avant validation.
             */
            Text::make('Origine')->sortable(),
            Text::make('Agrément CCC', 'ccc_agrement_id')->nullable()->hideFromIndex(),
            Text::make('Created At')->sortable(),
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
            new \App\Nova\Filters\OrigineDemandeCooperative,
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
        return [
            new ReplayCreationCooperative,
            new ValidateCooperative
        ];
    }
}
