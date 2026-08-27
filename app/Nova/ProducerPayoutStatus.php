<?php

namespace App\Nova;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Textarea;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * ============================================================================
 *  ÉTAT DU PAIEMENT PRODUCTEUR — CONSULTATION SEULE
 * ============================================================================
 *
 * Reflet de l'interrupteur maître de l'écran Push
 * « Paramétrages > Gestion des services > Transfert Producteur ».
 *
 * ⚠️ VOLONTAIREMENT NON MODIFIABLE. Cette table est une COPIE de la vérité de
 * Push : un champ éditable inviterait à « corriger » l'état ici, alors que le
 * prochain instantané reçu écraserait la correction sans prévenir — et
 * qu'entre-temps l'application mobile aurait affiché l'inverse de la réalité.
 *
 * Pour ouvrir ou fermer réellement le paiement, il faut basculer l'interrupteur
 * dans le back-office PUSH. Pour se resynchroniser sans attendre, utiliser
 * l'action « Resynchroniser depuis Push ».
 */
class ProducerPayoutStatus extends Resource
{
    public static $model = \App\Models\ProducerPayoutStatus::class;

    public static $title = 'service_code';

    public static $search = [
        'service_code', 'service_label',
    ];

    public static $group = 'Panelys';

    public static function label()
    {
        return 'Paiement producteur';
    }

    public function fields(Request $request)
    {
        return [
            ID::make('ID', 'id')->sortable()->exceptOnForms(),

            Text::make('Service', 'service_code')->sortable()->exceptOnForms(),

            Text::make('Libellé', 'service_label')->exceptOnForms(),

            Boolean::make('Paiement ouvert', 'is_open')->sortable()->exceptOnForms(),

            Text::make('État daté du', 'generated_at')
                ->exceptOnForms()
                ->displayUsing(function ($value) {
                    return $value ? Carbon::parse($value)->format('d/m/Y H:i:s') : '';
                })
                ->help("Horodatage posé par Push au moment où il a lu l'état."),

            Text::make('Source', 'source')
                ->exceptOnForms()
                ->help("« webhook » = poussé par Push, « pull » = relecture de notre part."),

            Textarea::make('Dernier message reçu', 'payload')
                ->onlyOnDetail()
                ->help('Brut, pour diagnostiquer un écart.'),

            Text::make('Mis à jour le', 'updated_at')
                ->exceptOnForms()
                ->displayUsing(function ($value) {
                    return $value ? Carbon::parse($value)->format('d/m/Y H:i:s') : '';
                }),
        ];
    }

    // ------------------------------------------------------------------------
    // CONSULTATION SEULE — voir l'avertissement en tête de classe
    // ------------------------------------------------------------------------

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
        return [
            new Actions\SyncProducerPayoutStatus,
        ];
    }
}
