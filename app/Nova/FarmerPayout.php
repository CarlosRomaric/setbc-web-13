<?php

namespace App\Nova;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Laravel\Nova\Fields\Badge;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\Code;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Textarea;

/**
 * ============================================================================
 *  LE PAIEMENT D'UN PRODUCTEUR VERS SON MOBILE MONEY
 * ============================================================================
 *
 * Une ligne = une opération Panelys « dépôt + transfert Mobile Money » :
 * l'argent est d'abord DÉPOSÉ sur le compte push du producteur (par matricule),
 * puis CASH-OUT vers son numéro Mobile Money. Ces deux volets réussissent ou
 * échouent séparément — c'est toute la raison d'être de la machine à états.
 *
 * ----------------------------------------------------------------------------
 *  LIRE L'ÉTAT SANS SE TROMPER
 * ----------------------------------------------------------------------------
 *
 *   Payé                          -> le transfert Mobile Money est RÉGLÉ. Fini.
 *   Dépôt fait, règlement en cours -> l'argent est sécurisé sur le compte push,
 *                                     le transfert est lancé mais pas confirmé.
 *                                     C'est NORMAL : le règlement est asynchrone.
 *   Dépôt fait, transfert à relancer -> le dépôt a réussi, le cash-out a échoué
 *                                     et il est relançable. Action « Relancer ».
 *   Échec du dépôt                -> rien n'est parti. Le producteur n'a rien reçu.
 *   Sans confirmation             -> aucun règlement confirmé après 48 h de
 *                                     vérifications. Vérification MANUELLE requise.
 *
 * ⚠️ « Dépôt fait, règlement en cours » N'EST PAS « payé ». L'achat lié est bien
 * marqué PAYE (l'argent du producteur est sécurisé), mais le transfert vers son
 * Mobile Money peut encore échouer : c'est justement pourquoi on garde ces lignes.
 *
 * ----------------------------------------------------------------------------
 *  CONSULTATION SEULE
 * ----------------------------------------------------------------------------
 *
 * Aucun champ n'est modifiable : partner_reference est la CLÉ D'IDEMPOTENCE
 * envoyée à Panelys, et les montants sont ceux déjà transmis. Les retoucher ici
 * ne changerait rien chez Panelys et ferait mentir la trace locale. Les deux seuls
 * gestes offerts sont des APPELS RÉELS à Panelys : « Relancer le transfert » et
 * « Vérifier le règlement ».
 */
class FarmerPayout extends Resource
{
    public static $model = \App\Models\FarmerPayout::class;

    public static $title = 'partner_reference';

    public static $search = [
        'partner_reference',
        'matricule',
        'receiver_reference',
        'deposit_reference',
        'payout_reference',
        'transaction_reason',
    ];

    public static $group = 'Paiement producteur';

    public static function label()
    {
        return 'Paiements Mobile Money';
    }

    public static function singularLabel()
    {
        return 'Paiement Mobile Money';
    }

    /**
     * La couleur de chaque état. Seul PAID est vert : tout ce qui n'est pas réglé
     * doit rester visuellement « en cours » ou « en échec », jamais rassurant.
     */
    public static function stateTypes(): array
    {
        $model = \App\Models\FarmerPayout::class;

        return [
            $model::STATE_DRAFT => 'info',
            $model::STATE_SENT => 'info',
            $model::STATE_COMPLETED_PENDING_SETTLEMENT => 'warning',
            $model::STATE_PARTIAL => 'warning',
            $model::STATE_DEPOSIT_FAILED => 'danger',
            $model::STATE_PAID => 'success',
            $model::STATE_PAYOUT_FAILED => 'danger',
            $model::STATE_STALE => 'danger',
        ];
    }

    /** Les libellés lisibles, repris du modèle pour ne pas les écrire deux fois. */
    public static function stateLabels(): array
    {
        $model = \App\Models\FarmerPayout::class;
        $labels = [];

        foreach (array_keys(self::stateTypes()) as $state) {
            $payout = new $model;
            $payout->state = $state;
            $labels[$state] = $payout->stateLabel();
        }

        return $labels;
    }

    public function fields(Request $request)
    {
        return [
            ID::make(__('ID'), 'id')->sortable(),

            Badge::make('État', 'state')
                ->map(self::stateTypes())
                ->labels(self::stateLabels())
                ->sortable(),

            BelongsTo::make('Producteur', 'farmer', 'App\Nova\Farmer')
                ->searchable()
                ->nullable()
                ->sortable(),

            Text::make('Matricule', 'matricule')->sortable(),

            /**
             * La destination des fonds, telle qu'elle est partie chez Panelys :
             * préfixe pays + numéro. On la montre en un seul morceau parce que c'est
             * ainsi qu'on la compare au numéro actif de la fiche producteur.
             */
            Text::make('Numéro destinataire', function () {
                $prefix = $this->receiver_prefix ? '+' . $this->receiver_prefix . ' ' : '';

                return $prefix . $this->receiver_reference;
            })->sortable(),

            Text::make('Opérateur', 'gateway')->sortable(),

            Text::make('Montant déposé', 'deposit_amount')
                ->displayUsing(function ($value) {
                    return number_format((float) $value, 0, ',', ' ') . ' FCFA';
                })
                ->sortable()
                ->help('La part déposée sur le compte push du producteur.'),

            Text::make('Montant transféré', 'payout_amount')
                ->displayUsing(function ($value) {
                    return number_format((float) $value, 0, ',', ' ') . ' FCFA';
                })
                ->sortable()
                ->help('La part envoyée vers le compte Mobile Money.'),

            BelongsTo::make('Délégué', 'delegue', 'App\Nova\User')
                ->searchable()
                ->nullable()
                ->hideFromIndex(),

            /**
             * L'achat à l'origine de l'opération, quand elle en vient d'un.
             *
             * Il n'existe PAS de clé étrangère : farmer_payouts ne connaît l'achat
             * que par son motif (« Achat <référence> »). On refait donc ici le même
             * rapprochement que Purchase::farmerPayout(), dans l'autre sens — une
             * seule règle, écrite dans le modèle, et deux vues qui la partagent.
             */
            Text::make('Achat lié', function () {
                $purchase = \App\Models\Purchase::forFarmerPayout($this->resource);

                if (! $purchase) {
                    return '<span style="color: #999;">—</span>';
                }

                return '<a href="/admin/resources/purchases/' . $purchase->id . '" '
                    . 'class="no-underline dim" style="color: #3b82f6; font-weight: 600;">'
                    . e($purchase->setbc_reference ?: $purchase->reference)
                    . '</a>';
            })->asHtml()->onlyOnDetail(),

            Text::make('Motif', 'transaction_reason')->hideFromIndex(),

            /**
             * ⚠️ LA CLÉ D'IDEMPOTENCE. Générée et persistée AVANT tout appel réseau,
             * jamais régénérée — y compris au retry. C'est elle qui empêche un
             * double paiement quand la réponse de Panelys se perd.
             */
            Text::make('Référence partenaire', 'partner_reference')
                ->hideFromIndex()
                ->help("Clé d'idempotence envoyée à Panelys. Ne change jamais, retry compris."),

            Text::make('Référence dépôt', 'deposit_reference')->hideFromIndex(),

            Text::make('Référence transfert', 'payout_reference')->hideFromIndex(),

            Text::make('Numéro émetteur', 'sender_number')->onlyOnDetail(),

            Number::make('Point de vente', 'pos_id')->onlyOnDetail(),

            Text::make('Code Panelys', 'panelys_code')->hideFromIndex(),

            Textarea::make('Message Panelys', 'panelys_message')->onlyOnDetail(),

            Boolean::make('Transfert relançable', 'payout_retryable')
                ->hideFromIndex()
                ->help("Panelys accepte une relance du seul volet Mobile Money, sans rejouer le dépôt."),

            Number::make('Tentatives', 'attempts')->hideFromIndex(),

            Text::make('Envoyée le', 'sent_at')
                ->displayUsing(function ($value) {
                    return $value ? Carbon::parse($value)->format('d/m/Y H:i:s') : '';
                })
                ->hideFromIndex(),

            Text::make('Dernière vérification', 'last_checked_at')
                ->displayUsing(function ($value) {
                    return $value ? Carbon::parse($value)->format('d/m/Y H:i:s') : '';
                })
                ->hideFromIndex(),

            Text::make('Réglée le', 'settled_at')
                ->displayUsing(function ($value) {
                    return $value ? Carbon::parse($value)->format('d/m/Y H:i:s') : '';
                })
                ->sortable(),

            Code::make('Réponse Panelys', 'raw_response')
                ->json()
                ->onlyOnDetail()
                ->help('La réponse brute, pour diagnostiquer un écart avec Panelys.'),

            Text::make('Créée le', 'created_at')
                ->displayUsing(function ($value) {
                    return $value ? Carbon::parse($value)->format('d/m/Y H:i:s') : '';
                })
                ->sortable(),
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
        return [
            new Filters\FarmerPayoutState,
            new Filters\FarmerPayoutGateway,
        ];
    }

    public function lenses(Request $request)
    {
        return [];
    }

    public function actions(Request $request)
    {
        return [
            new Actions\RetryFarmerPayout,
            new Actions\CheckFarmerPayoutSettlement,
        ];
    }
}
