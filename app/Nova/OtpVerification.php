<?php

namespace App\Nova;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Laravel\Nova\Fields\Badge;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Text;

/**
 * ============================================================================
 *  LA PREUVE QU'UN PRODUCTEUR A CONFIRMÉ UN NUMÉRO
 * ============================================================================
 *
 * Une ligne = un code envoyé par SMS au producteur pour confirmer un numéro
 * Mobile Money, et ce qu'il en est advenu.
 *
 * C'est la pièce qui répond à la seule question qui compte en cas de litige :
 * « qui a désigné ce numéro, quand, et le producteur l'a-t-il confirmé ? ».
 * La ressource « Numéros Mobile Money » dit où va l'argent AUJOURD'HUI ; celle-ci
 * dit COMMENT il en est arrivé là.
 *
 * ⚠️ LE CODE LUI-MÊME N'EST PAS AFFICHABLE, ET N'EST PAS STOCKÉ. La colonne
 * code_hash ne contient qu'une EMPREINTE : un code lisible en base — donc à
 * l'écran — permettrait de confirmer un numéro à la place du producteur, ce que
 * tout ce parcours existe précisément pour empêcher. Elle n'apparaît nulle part
 * ici, et ce n'est pas un oubli.
 *
 * ⚠️ Consultation seule : ces lignes sont des FAITS HISTORIQUES. Les modifier,
 * c'est réécrire une preuve.
 */
class OtpVerification extends Resource
{
    public static $model = \App\Models\OtpVerification::class;

    public static $title = 'mobile_money_phone';

    public static $search = [
        'mobile_money_phone',
        'farmer_phone',
    ];

    public static $group = 'Paiement producteur';

    public static function label()
    {
        return 'Confirmations de numéro';
    }

    public static function singularLabel()
    {
        return 'Confirmation de numéro';
    }

    public function fields(Request $request)
    {
        return [
            ID::make(__('ID'), 'id')->sortable(),

            BelongsTo::make('Producteur', 'farmer', 'App\Nova\Farmer')
                ->searchable()
                ->sortable(),

            Text::make('Numéro confirmé', 'mobile_money_phone')
                ->sortable()
                ->help('Le numéro Mobile Money que ce code devait confirmer.'),

            /**
             * Trois états, et ils ne se recouvrent pas : un code vérifié le reste
             * même une fois expiré — c'est la vérification qui fait la preuve, pas
             * la fraîcheur du code.
             */
            Badge::make('État', function () {
                if ($this->verified_at !== null) {
                    return 'VERIFIED';
                }

                return $this->expires_at && $this->expires_at->isPast() ? 'EXPIRED' : 'PENDING';
            })->map([
                'VERIFIED' => 'success',
                'PENDING' => 'warning',
                'EXPIRED' => 'danger',
            ])->labels([
                'VERIFIED' => 'Confirmé',
                'PENDING' => 'En attente',
                'EXPIRED' => 'Expiré sans confirmation',
            ]),

            Text::make('Confirmé le', 'verified_at')
                ->displayUsing(function ($value) {
                    return $value ? Carbon::parse($value)->format('d/m/Y H:i:s') : '';
                })
                ->sortable(),

            Text::make('Numéro du producteur', 'farmer_phone')
                ->hideFromIndex()
                ->help("Le numéro de la FICHE au moment de l'envoi — c'est là qu'est parti le SMS."),

            Text::make('Code envoyé au numéro Mobile Money le', 'mobile_money_code_sent_at')
                ->displayUsing(function ($value) {
                    return $value ? Carbon::parse($value)->format('d/m/Y H:i:s') : '';
                })
                ->hideFromIndex()
                ->help('Vide : seul le code du producteur a été demandé.'),

            Number::make('Essais', 'attempts')
                ->hideFromIndex()
                ->help('Nombre de codes saisis. Un compteur élevé sans confirmation mérite un regard.'),

            Number::make('Essais du code Mobile Money', 'mobile_money_attempts')
                ->hideFromIndex(),

            Text::make('Expire le', 'expires_at')
                ->displayUsing(function ($value) {
                    return $value ? Carbon::parse($value)->format('d/m/Y H:i:s') : '';
                })
                ->hideFromIndex(),

            BelongsTo::make('Demandé par', 'author', 'App\Nova\User')
                ->searchable()
                ->nullable()
                ->hideFromIndex()
                ->help('Le délégué qui a lancé la demande de confirmation.'),

            Text::make('Demandé le', 'created_at')
                ->displayUsing(function ($value) {
                    return $value ? Carbon::parse($value)->format('d/m/Y H:i:s') : '';
                })
                ->sortable(),
        ];
    }

    // ------------------------------------------------------------------------
    // CONSULTATION SEULE — ce sont des preuves, voir l'en-tête de classe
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
        return [
            new Filters\OtpVerificationState,
        ];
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
