<?php

namespace App\Nova;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;

/**
 * ============================================================================
 *  OPÉRATEURS MOBILE MONEY DU PAIEMENT PRODUCTEUR — CONSULTATION SEULE
 * ============================================================================
 *
 * Reflet des interrupteurs par opérateur de l'écran Push
 * « Paramétrages > Gestion des services > Transfert Producteur ».
 *
 * ⚠️ « Opérateur actif » est l'interrupteur DE L'OPÉRATEUR SEUL. Un opérateur
 * actif reste inutilisable si le paiement producteur est fermé : l'interrupteur
 * maître ferme tout. C'est la colonne « Utilisable » qui donne l'état réel, celui
 * que voit le délégué.
 *
 * ⚠️ VOLONTAIREMENT NON MODIFIABLE : copie de la vérité de Push, voir
 * ProducerPayoutStatus.
 */
class ProducerPayoutOperator extends Resource
{
    public static $model = \App\Models\ProducerPayoutOperator::class;

    public static $title = 'operator_label';

    public static $search = [
        'operator_code', 'operator_label', 'service_code',
    ];

    public static $group = 'Panelys';

    public static function label()
    {
        return 'Opérateurs paiement producteur';
    }

    public function fields(Request $request)
    {
        return [
            ID::make('ID', 'id')->sortable()->exceptOnForms(),

            Text::make('Service', 'service_code')->sortable()->exceptOnForms(),

            Text::make('Code', 'operator_code')->sortable()->exceptOnForms(),

            Text::make('Opérateur', 'operator_label')->sortable()->exceptOnForms(),

            Boolean::make('Opérateur actif', 'is_available')
                ->sortable()
                ->exceptOnForms()
                ->help("L'interrupteur de cet opérateur seul. À croiser avec l'état du paiement."),

            Boolean::make('Utilisable', function () {
                // L'état réel, celui que voit le délégué : le paiement doit être
                // ouvert ET l'opérateur actif.
                $status = \App\Models\ProducerPayoutStatus::current($this->service_code);

                return $status !== null && $status->is_open && (bool) $this->is_available;
            })->exceptOnForms(),

            Text::make('État daté du', 'generated_at')
                ->exceptOnForms()
                ->displayUsing(function ($value) {
                    return $value ? Carbon::parse($value)->format('d/m/Y H:i:s') : '';
                }),

            Text::make('Source', 'source')->exceptOnForms(),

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
