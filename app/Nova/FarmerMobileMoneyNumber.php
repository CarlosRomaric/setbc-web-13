<?php

namespace App\Nova;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Laravel\Nova\Fields\Badge;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;

/**
 * ============================================================================
 *  QUEL NUMÉRO MOBILE MONEY POUR QUEL PRODUCTEUR ?
 * ============================================================================
 *
 * Une ligne = un numéro qu'un producteur a, un jour, désigné comme destinataire
 * de ses paiements. Un producteur peut en avoir eu PLUSIEURS dans le temps
 * (nouvelle SIM, changement d'opérateur, erreur corrigée) : on les garde tous.
 *
 *   Actif   -> le numéro d'AUJOURD'HUI, celui vers lequel l'argent part.
 *   Ancien  -> un numéro précédent, conservé comme trace.
 *
 * ----------------------------------------------------------------------------
 *  UN SEUL NUMÉRO ACTIF PAR PRODUCTEUR
 * ----------------------------------------------------------------------------
 *
 * Et un numéro actif n'appartient qu'à UN producteur — sinon l'argent de l'un
 * partirait chez l'autre. Deux producteurs peuvent en revanche partager un même
 * numéro ANCIEN, et c'est normal.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ CONSULTATION SEULE, ET CE N'EST PAS UNE COMMODITÉ
 * ----------------------------------------------------------------------------
 *
 * Un numéro ne devient actif qu'APRÈS confirmation par un code SMS envoyé AU
 * PRODUCTEUR (voir OtpService, et la ressource « Confirmations de numéro » qui en
 * garde la trace). Ouvrir la saisie ici permettrait de désigner un numéro sans
 * cette confirmation : le contrôle qui empêche un délégué de faire virer l'argent
 * chez lui tomberait, et rien dans l'historique ne le montrerait.
 *
 * Pour changer de numéro, il faut donc passer par le parcours de confirmation.
 */
class FarmerMobileMoneyNumber extends Resource
{
    public static $model = \App\Models\FarmerMobileMoneyNumber::class;

    public static $title = 'phone';

    public static $search = [
        'phone',
    ];

    public static $group = 'Paiement producteur';

    public static function label()
    {
        return 'Numéros Mobile Money';
    }

    public static function singularLabel()
    {
        return 'Numéro Mobile Money';
    }

    public function fields(Request $request)
    {
        return [
            ID::make(__('ID'), 'id')->sortable(),

            BelongsTo::make('Producteur', 'farmer', 'App\Nova\Farmer')
                ->searchable()
                ->sortable(),

            Text::make('Numéro', 'phone')->sortable(),

            /**
             * L'opérateur se DÉDUIT du préfixe du numéro (07 Orange, 05 MTN,
             * 01 Moov) : la colonne n'existe pas, et c'est voulu — une colonne
             * saisie pourrait contredire le numéro, une déduction ne le peut pas.
             * Même table de préfixes que Purchase::mobileMoneyOperator().
             */
            Text::make('Opérateur', function () {
                return self::operatorFor($this->phone) ?: '—';
            })->sortable(),

            Badge::make('Statut', 'status')
                ->map([
                    \App\Models\FarmerMobileMoneyNumber::STATUS_ACTIVE => 'success',
                    \App\Models\FarmerMobileMoneyNumber::STATUS_INACTIVE => 'info',
                ])
                ->labels([
                    \App\Models\FarmerMobileMoneyNumber::STATUS_ACTIVE => 'Actif',
                    \App\Models\FarmerMobileMoneyNumber::STATUS_INACTIVE => 'Ancien',
                ])
                ->sortable(),

            Text::make('Préfixe pays', 'receiver_prefix')
                ->hideFromIndex()
                ->help("Le préfixe pays exigé par le transfert Mobile Money (« 225 »)."),

            Text::make('Point de vente', 'pos_id')
                ->hideFromIndex()
                ->help("Le terminal transmis par le mobile à l'achat, resservi au versement."),

            BelongsTo::make('Confirmé par', 'author', 'App\Nova\User')
                ->nullable()
                ->searchable()
                ->hideFromIndex()
                ->help("Le délégué qui a fait confirmer ce numéro. Vide pour les reprises de données."),

            Text::make('Créé le', 'created_at')
                ->displayUsing(function ($value) {
                    return $value ? Carbon::parse($value)->format('d/m/Y H:i:s') : '';
                })
                ->sortable(),

            Text::make('Modifié le', 'updated_at')
                ->displayUsing(function ($value) {
                    return $value ? Carbon::parse($value)->format('d/m/Y H:i:s') : '';
                })
                ->hideFromIndex(),
        ];
    }

    /**
     * L'opérateur d'un numéro ivoirien à 10 chiffres, ou null si le préfixe n'est
     * pas reconnu. On normalise d'abord (chiffres seuls, 10 derniers) pour qu'un
     * numéro écrit « +225 07… » soit lu comme « 07… ».
     */
    public static function operatorFor(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        if (strlen($digits) < 10) {
            return null;
        }

        $prefixes = [
            '07' => \App\Models\Purchase::MM_OPERATOR_ORANGE,
            '05' => \App\Models\Purchase::MM_OPERATOR_MTN,
            '01' => \App\Models\Purchase::MM_OPERATOR_MOOV,
        ];

        return $prefixes[substr(substr($digits, -10), 0, 2)] ?? null;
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
        return [
            new Filters\MobileMoneyNumberStatus,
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
