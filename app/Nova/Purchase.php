<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Fields\Badge;
use App\Nova\Filters\PurchaseDate;
use Laravel\Nova\Http\Requests\NovaRequest;
use Carbon\Carbon;
use App\Nova\Metrics\NewPurchases;
use App\Nova\Metrics\PurchaseSum;
use App\Nova\Filters\UnpaidPurchases;
use App\Nova\Filters\PurchasesWithoutItems;
use App\Nova\Actions\FailedPendingPaiement;
use App\Nova\Actions\ValidateAndFixPurchaseItems;
use App\Nova\Filters\PurchaseGateway;
use Illuminate\Support\Facades\Redis;

class Purchase extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\Purchase::class;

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
    /**
     * ⚠️ LE PLAFOND DES RÉSULTATS QUAND UN AUTRE FORMULAIRE CHERCHE UN ACHAT.
     *
     * Le lien « Purchase » du dépôt-vente est en mode recherche (voir
     * App\Nova\DepotVente). Sans plafond, Nova renvoie TOUS les achats qui
     * correspondent à ce qui est tapé (Resource::$relatableSearchResults vaut
     * null par défaut) : avec ~305 000 achats en PROD, taper « 1 » ramenait des
     * dizaines de milliers de lignes au navigateur. 50 suffit pour choisir.
     */
    public static $relatableSearchResults = 50;

    public static $search = [
        'id', 'reference', 'amount_push', 'mobile_money_phone'
    ];

    public static $group = 'Achats';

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

            Text::make('Request Data', function () {
                // Retrieve the JSON object from Redis
                $redisKey = 'achats:' . $this->id;
                $redis = app('redis');
                $jsonData = $redis->get($redisKey);

                // Decode JSON to an array (if you need to manipulate it)
                $data = json_decode($jsonData, true);

                // Format the JSON data as pretty-printed
                $formattedJson = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

                return $formattedJson;
            })->displayUsing(function ($value) {
                // Call jsonPrettyPrint using $this reference
                $formattedValue = '<pre style="background-color: #f6f8fa; padding: 10px; border-radius: 5px; font-family: monospace; color: #333;">' . 
                                  $this->jsonPrettyPrint($value) . 
                                  '</pre>';
                return $formattedValue;
            })->onlyOnDetail()->asHtml(),

            Text::make('Reference')->sortable(),

            BelongsTo::make('Farmer', 'farmer', 'App\Nova\Farmer')->searchable()->sortable(),

            BelongsTo::make('User', 'user', 'App\Nova\User')->searchable()->sortable(),

            Text::make('Amount Push')
                ->displayUsing(function ($value) {
                    return number_format($value, 2, ".", " ");
                })
                ->sortable(),

            Text::make('Cash Amount', 'cash_amount')
                ->displayUsing(function ($value) {
                    return number_format($value, 2, ".", " ");
                })
                ->sortable(),

            // ================================================================
            //  LE RÈGLEMENT DU PRODUCTEUR VERS SON MOBILE MONEY
            // ================================================================
            //
            // Un achat se règle par l'un de DEUX canaux, et la répartition des
            // montants ne se lit pas de la même façon dans les deux cas :
            //
            //   Direct       -> amount_push est crédité sur la carte push.
            //                   deposit_amount est vide, et c'est normal.
            //   Mobile Money -> la carte push n'est JAMAIS créditée (amount_push
            //                   vaut 0) ; c'est deposit_amount qui part vers le
            //                   compte Mobile Money du producteur.
            //
            // Sans le canal sous les yeux, un « Amount Push » à 0 se lit comme un
            // paiement manquant alors que le producteur a bien été payé.

            // ⚠️ Le badge se calcule, il ne lit PAS la colonne gateway telle quelle.
            // Un achat direct ne porte aucune valeur (NULL), comme tout l'historique
            // antérieur à cette fonctionnalité : mappé directement, ce NULL ne
            // correspondrait à aucun type de badge et l'affichage partirait en
            // vrille. On replie donc les deux cas sur deux clés toujours définies,
            // exactement comme l'accesseur gateway_label du modèle.
            // Le tri par canal se fait par le filtre « Canal de paiement », qui
            // porte la même règle.
            Badge::make('Canal', function () {
                return $this->isMobileMoney() ? 'MOBILE_MONEY' : 'DIRECT';
            })->map([
                'MOBILE_MONEY' => 'success',
                'DIRECT' => 'info',
            ])->labels([
                'MOBILE_MONEY' => \App\Models\Purchase::LABEL_MOBILE_MONEY,
                'DIRECT' => \App\Models\Purchase::LABEL_DIRECT,
            ]),

            Text::make('Numéro Mobile Money', 'mobile_money_phone')
                ->displayUsing(function ($value) {
                    if (empty($value)) {
                        return '—';
                    }

                    // L'opérateur se déduit du préfixe du numéro : on l'affiche à
                    // côté pour que le support n'ait pas à le reconnaître de tête.
                    $operator = $this->mobileMoneyOperator();

                    return $operator ? $value . ' (' . $operator . ')' : $value;
                })
                ->help("La destination FIGÉE des fonds de cet achat : le numéro confirmé par le producteur au moment de l'achat. Il ne change pas s'il en désigne un autre plus tard."),

            Text::make('Montant Mobile Money', 'deposit_amount')
                ->displayUsing(function ($value) {
                    return is_null($value) ? '—' : number_format((float) $value, 2, ".", " ");
                })
                ->hideFromIndex()
                ->help("La part versée vers le compte Mobile Money. Vide sur un achat direct, où elle n'aurait pas de sens."),

            Text::make('Montant total', 'total_amount_purchase')
                ->displayUsing(function () {
                    // displayTotalAmount() retombe sur la somme des sacs pesés pour
                    // les achats antérieurs à cette colonne : sans ce repli, tout
                    // l'historique afficherait 0.
                    return number_format($this->displayTotalAmount(), 2, ".", " ");
                })
                ->sortable()
                ->hideFromIndex(),

            /**
             * L'OPÉRATION PANELYS de cet achat — dépôt sur le compte push du
             * producteur, puis transfert vers son Mobile Money.
             *
             * ⚠️ « Achat PAYE » ne veut PAS dire « transfert Mobile Money réglé ».
             * L'achat passe à PAYE dès que le DÉPÔT aboutit : l'argent du producteur
             * est sécurisé, mais le cash-out vers son opérateur suit sa propre
             * machine à états, de façon asynchrone, et peut encore échouer. C'est
             * cet écart que ce bloc rend visible — sans lui, un transfert en échec
             * ressemble à un achat parfaitement payé.
             *
             * onlyOnDetail : le rapprochement est une requête par ligne (voir
             * Purchase::farmerPayout()). Sur une liste, ce serait un N+1.
             */
            Text::make('Paiement Mobile Money', function () {
                if (! $this->isMobileMoney()) {
                    return '<span style="color: #999;">Achat direct — pas de transfert Mobile Money.</span>';
                }

                $payout = $this->farmerPayout();

                if (! $payout) {
                    return '<span style="color: #b45309;">Aucune opération Panelys rapprochée de cet achat. '
                        . 'Achat antérieur au versement automatique, ou motif absent.</span>';
                }

                $colors = [
                    \App\Models\FarmerPayout::STATE_PAID => '#16a34a',
                    \App\Models\FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT => '#b45309',
                    \App\Models\FarmerPayout::STATE_PARTIAL => '#b45309',
                    \App\Models\FarmerPayout::STATE_SENT => '#2563eb',
                    \App\Models\FarmerPayout::STATE_DRAFT => '#2563eb',
                ];
                $color = $colors[$payout->state] ?? '#dc2626';

                $url = '/admin/resources/farmer-payouts/' . $payout->id;

                return '<div>'
                    . '<div style="font-weight: 600; color: ' . $color . ';">' . e($payout->stateLabel()) . '</div>'
                    . '<div style="margin-top: 4px;">Destinataire : ' . e($payout->receiver_reference)
                    . ' — ' . e($payout->gateway) . '</div>'
                    . '<div>Déposé : ' . number_format((float) $payout->deposit_amount, 0, ',', ' ') . ' FCFA'
                    . ' | Transféré : ' . number_format((float) $payout->payout_amount, 0, ',', ' ') . ' FCFA</div>'
                    . ($payout->panelys_message
                        ? '<div style="margin-top: 4px; color: #666;">Panelys : ' . e($payout->panelys_message) . '</div>'
                        : '')
                    . '<div style="margin-top: 6px;"><a href="' . $url . '" class="no-underline dim" '
                    . 'style="color: #3b82f6; font-weight: 600;">Voir l\'opération ' . e($payout->partner_reference) . '</a></div>'
                    . '</div>';
            })->asHtml()->onlyOnDetail(),

            Text::make('Total Purchase Items Amount', function () {
                $total = $this->purchaseItems->sum('amount');
                return number_format($total, 2, ".", " ") . ' FCFA';
            })->onlyOnDetail(),

            Text::make('Latitude')->nullable()->hideFromIndex(),

            Text::make('Longitude')->nullable()->hideFromIndex(),

            Text::make('Origin')->sortable()->default('ONLINE'),

            Text::make('Type')->nullable(),

            /**
             * ⚠️ LA CAMPAGNE D'UN ACHAT EST OBLIGATOIRE — PLUS DE « nullable() ».
             *
             * Même défaut que le champ « Agribusiness » de App\Nova\User : la
             * liste déroulante charge les campagnes AVANT de retenir celle de
             * l'achat, et un enregistrement envoyé avant la fin partait VIDE.
             * « nullable() » l'aurait accepté, et l'achat aurait disparu de toutes
             * les statistiques, extractions et quotas de sa campagne — `year_id`
             * est LA référence de campagne, plus fiable que la date du terminal.
             *
             * La liste est courte (13 campagnes) : aucun effacement constaté en
             * PROD au 28/10/2026, et aucun achat sans campagne. Sans « nullable() »,
             * Nova pose lui-même « required » : un champ vide est refusé.
             */
            BelongsTo::make('Year', 'year', 'App\Nova\Year')->sortable(),

            Text::make('Reference Synchro')->nullable()->hideFromIndex(),

            Text::make('Monitoring Activity', function () {
                // Fast lookup using Redis index (run: php artisan monitoring:index-purchases --fresh)
                if (!$this->reference_synchro) {
                    return '<span style="color: #999;">N/A</span>';
                }

                $activityId = Redis::get("activity_purchase:{$this->reference_synchro}");

                if (!$activityId) {
                    return '<span style="color: #999;">Not Found</span>';
                }

                $url = '/admin/resources/monitoring-activities/' . $activityId;

                return '<a href="' . $url . '" class="no-underline dim" style="color: #3b82f6; font-weight: 600;">' .
                       'View Activity #' . $activityId .
                       '</a>';
            })->asHtml()->onlyOnDetail(),

            Text::make('Status')->nullable()
                ->displayUsing(function ($status) {
                    // IMPAYE en attente de la reponse de Push : ni echoue ni paye.
                    if ($status === 'IMPAYE' && $this->resource->paiementEnVerification()) {
                        return 'IMPAYE - en verification Push (ne pas relancer)';
                    }

                    return $status;
                }),

            Text::make('Certifications')->nullable(),

            Text::make('Created At', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
                }),

            Text::make('Updated At')->sortable()->hideFromIndex(),
            HasMany::make('PurchaseItems'),
            HasMany::make('PaiementFaileds'),
            HasMany::make('DepotVentes'),
            HasMany::make('Verified Purchases', 'verifiedPurchase', 'App\Nova\VerifiedPurchase')

        ];
    }

    public function jsonPrettyPrint($json)
    {
        $json = json_encode(json_decode($json), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $json = preg_replace('/([{}\[\],])/m', '<span style="color: #e67e22;">$1</span>', $json);
        $json = preg_replace('/"([^"]+)"\s*:\s*/', '<span style="color: #3498db;">"$1"</span>: ', $json);
        $json = preg_replace('/:\s*("(?:[^"\\\\]|\\\\.)*")/', ': <span style="color: #e74c3c;">$1</span>', $json);

        return $json;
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
            new NewPurchases(),
            new PurchaseSum()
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
            new PurchaseDate,
            new UnpaidPurchases,
            new PurchaseGateway,
            new PurchasesWithoutItems,
            new Filters\CashAmountGreaterThan,
            new Filters\PurchasesWithSealedsOver100kg,
            new Filters\PurchasesWithDuplicateCodes,
            new Filters\DuplicatePurchasesByAttributes,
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

        /*
        * Get the actions available for the resource.
        *
        * @param  \Illuminate\Http\Request  $request
        * @return array
        */
       public function actions(Request $request)
       {
           return [
               new FailedPendingPaiement,
               new ValidateAndFixPurchaseItems
           ];
       }
   }