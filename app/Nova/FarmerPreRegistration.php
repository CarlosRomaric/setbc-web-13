<?php

namespace App\Nova;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Laravel\Nova\Fields\HasOne;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * ============================================================================
 *  CARTES DOUBLÉES D'UN PRÉ-ENREGISTREMENT
 * ============================================================================
 *
 * Les fiches carte (kyc '0'/'1') dont le producteur avait d'abord été
 * pré-enregistré depuis le mobile (kyc '-2', même téléphone). Les deux fiches
 * restent distinctes ; depuis le 14/10/2026 les nouveaux achats d'un tel
 * producteur vont à la fiche carte (PurchaseFarmerResolver).
 *
 * Consultation seule.
 */
class FarmerPreRegistration extends Resource
{
    public static $model = \App\Models\Farmer::class;

    public static $title = 'identifier';

    public static $search = [
        'identifier',
        'firstname',
        'lastname',
        'phone',
    ];

    public static function label()
    {
        return 'Cartes avec pré-enregistrement';
    }

    public static function singularLabel()
    {
        return 'Carte avec pré-enregistrement';
    }

    public static function uriKey()
    {
        return 'farmer-pre-registrations';
    }

    public static function indexQuery(NovaRequest $request, $query)
    {
        return $query->whereIn('kyc', \App\Models\Farmer::KYC_CARTE)
            ->whereHas('preRegistration')
            ->with('preRegistration.agribusiness');
    }

    public static function detailQuery(NovaRequest $request, $query)
    {
        return static::indexQuery($request, $query);
    }

    public function fields(Request $request)
    {
        return [
            ID::make(__('ID'), 'id')->onlyOnDetail(),

            Text::make('Matricule carte', 'identifier')->sortable(),
            Text::make('kyc')->sortable(),
            Text::make('Nom', function () {
                return trim($this->lastname . ' ' . $this->firstname);
            }),
            Text::make('Téléphone', 'phone')->sortable(),

            Text::make('Matricule pré-enregistré', function () {
                return optional($this->preRegistration)->identifier;
            }),
            Text::make('Coopérative (pré-enregistrement)', function () {
                return optional(optional($this->preRegistration)->agribusiness)->name;
            }),
            Text::make('Pré-enregistré le', function () {
                $date = optional($this->preRegistration)->created_at;

                return $date ? Carbon::parse($date)->format('d/m/Y H:i') : null;
            }),

            HasOne::make('Fiche pré-enregistrée', 'preRegistration', Farmer::class),
        ];
    }

    public static function authorizedToCreate(Request $request)
    {
        return false;
    }

    public function authorizedToUpdate(Request $request)
    {
        return false;
    }

    public function authorizedToDelete(Request $request)
    {
        return false;
    }

    public function cards(Request $request)
    {
        return [];
    }

    public function filters(Request $request)
    {
        return [];
    }

    public function lenses(Request $request)
    {
        return [];
    }

    public function actions(Request $request)
    {
        return [];
    }
}
