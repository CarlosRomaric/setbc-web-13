<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Boolean;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\HasMany;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Panel;
use Illuminate\Support\Facades\Redis;
use Carbon\Carbon;

class Agribusiness extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\Agribusiness::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'name';

    public static function label()
    {
        return 'Cooperatives'; // Set your custom display name here
    }

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    /**
     * ⚠️ LE PLAFOND DES RÉSULTATS QUAND UN AUTRE FORMULAIRE CHERCHE UNE COOPÉRATIVE.
     *
     * Les liens « coopérative » des fiches utilisateur, magasin, dépôt-vente et
     * activité sont en mode recherche. Sans plafond, Nova renvoie TOUTES les
     * coopératives qui correspondent à ce qui est tapé (Resource::$relatableSearchResults
     * vaut null par défaut) : « SOCIETE » les ramènerait presque toutes.
     */
    public static $relatableSearchResults = 50;

    public static $search = [
        'id', 'name', 'sigle', 'reference', 'email','phone'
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
            ID::make('id'),

            Text::make('reference')->sortable(),

            Text::make('Name')->sortable(),

            Text::make('Sigle')->sortable(),

            Text::make('Address')->sortable(),

            Text::make('Email')->sortable(),

            Text::make('Created Year')->sortable(),

            Number::make('SMS Amount')->sortable(),

            // BelongsTo::make('Delegation', 'delegation', Delegation::class)->sortable(),

            Text::make('Departement')->sortable(),

            Text::make('City')->sortable(),

            Text::make('Phone')->sortable(),

            Text::make('Manager')->sortable(),

            Text::make('Pos ID')->sortable(),

            Number::make('Status')->sortable(),

            // Accès à l'achat interopérabilité (Mobile Money) — voir
            // App\Support\InteroperabiliteAccess. Décocher ferme le parcours
            // à la coopérative : le mobile bascule ses délégués en achat direct.
            // Modifiable par DEVELOPER et ADMINISTRATEUR seulement.
            Boolean::make('Interopérabilité ouverte', 'interop_ouvert')
                ->sortable()
                ->readonly(function ($request) {
                    return ! $request->user()->hasRole('DEVELOPER')
                        && ! $request->user()->hasRole('ADMINISTRATEUR');
                })
                ->help("Décoché : les délégués de cette coopérative ne peuvent plus faire d'achat Mobile Money."),

            Text::make('ID SETBC Coop', 'idSetbcCoop')
                ->sortable()
                ->rules('nullable', 'string', 'max:255')
                ->help('Unique identifier for SETBC cooperative'),

            BelongsTo::make('DelegationRegional','delegation'),

            Text::make('Created At', 'created_at')
                ->sortable()
                ->displayUsing(function ($createdAt) {
                    return Carbon::parse($createdAt)->format('d/m/Y H:i:s');
                }),
            Text::make('Updated At')
                ->hideFromIndex()
                ->sortable(),
            HasMany::make('Users'),
            HasMany::make('Storages'),

            HasMany::make('Delegue Purchases', 'deleguePurchases', Purchase::class),

            HasMany::make('Chargements', 'chargements', Chargement::class),

            // Pas de liste « Monitoring Activities » ici : Nova la trie par id
            // décroissant et SQL Server parcourait toute la table (98 Go) pour
            // trouver 5 lignes de la coopérative — 233 Go lus et 55 s par
            // affichage, constaté le 06/11/2026. La page dédiée ci-dessous,
            // filtrée et paginée, la remplace.

            // Link to dedicated monitoring page (DEVELOPER role only)
            Text::make('Monitoring Page', function () {
                if (!auth()->user()->hasRole('DEVELOPER')) {
                    return null;
                }

                $url = route('backend.cooperative.monitoring.index', ['agribusiness' => $this->id]);
                return '<a href="' . $url . '" class="btn btn-primary btn-sm" target="_blank" style="display: inline-flex; align-items: center; gap: 0.5rem;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                        <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"/>
                        <path d="M9.05 4.05a.5.5 0 0 1 .707 0L11.5 5.793l1.743-1.743a.5.5 0 0 1 .707.707L12.207 6.5l1.743 1.743a.5.5 0 0 1-.707.707L11.5 7.207 9.757 8.95a.5.5 0 0 1-.707-.707L10.793 6.5 9.05 4.757a.5.5 0 0 1 0-.707zM3 6.5a.5.5 0 0 1 .5-.5h5a.5.5 0 0 1 0 1h-5a.5.5 0 0 1-.5-.5zm0 3a.5.5 0 0 1 .5-.5h3a.5.5 0 0 1 0 1h-3a.5.5 0 0 1-.5-.5z"/>
                    </svg>
                    View All Activities
                </a>';
            })->asHtml()->onlyOnDetail(),

            // Link to duplicate purchase checker (DEVELOPER role only)
            Text::make('Duplicate Checker', function () {
                if (!auth()->user()->hasRole('DEVELOPER')) {
                    return null;
                }

                $url = url('/developer/duplicate-checker?reference=' . urlencode($this->reference));
                return '<a href="' . $url . '" class="btn btn-warning btn-sm" target="_blank" style="display: inline-flex; align-items: center; gap: 0.5rem;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                        <path d="M2.5 1A1.5 1.5 0 0 0 1 2.5v11A1.5 1.5 0 0 0 2.5 15h6.086a1.5 1.5 0 0 0 1.06-.44l4.915-4.914A1.5 1.5 0 0 0 15 8.586V2.5A1.5 1.5 0 0 0 13.5 1h-11zM2 2.5a.5.5 0 0 1 .5-.5h11a.5.5 0 0 1 .5.5V8H9.5A1.5 1.5 0 0 0 8 9.5V14H2.5a.5.5 0 0 1-.5-.5v-11zm7 11.293V9.5a.5.5 0 0 1 .5-.5h4.293L9 13.793z"/>
                    </svg>
                    Check Duplicates
                </a>';
            })->asHtml()->onlyOnDetail(),

            // Link to farmers with purchases page
            Text::make('Producteurs avec Achats', function () {
                $url = route('backend.cooperative.farmers.index', ['agribusiness' => $this->id]);
                return '<a href="' . $url . '" class="btn btn-success btn-sm" target="_blank" style="display: inline-flex; align-items: center; gap: 0.5rem; background-color: #10B981; color: white; padding: 0.5rem 1rem; border-radius: 0.375rem; text-decoration: none;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                        <path d="M15 14s1 0 1-1-1-4-5-4-5 3-5 4 1 1 1 1h8zm-7.978-1A.261.261 0 0 1 7 12.996c.001-.264.167-1.03.76-1.72C8.312 10.629 9.282 10 11 10c1.717 0 2.687.63 3.24 1.276.593.69.758 1.457.76 1.72l-.008.002a.274.274 0 0 1-.014.002H7.022zM11 7a2 2 0 1 0 0-4 2 2 0 0 0 0 4zm3-2a3 3 0 1 1-6 0 3 3 0 0 1 6 0zM6.936 9.28a5.88 5.88 0 0 0-1.23-.247A7.35 7.35 0 0 0 5 9c-4 0-5 3-5 4 0 .667.333 1 1 1h4.216A2.238 2.238 0 0 1 5 13c0-1.01.377-2.042 1.09-2.904.243-.294.526-.569.846-.816zM4.92 10A5.493 5.493 0 0 0 4 13H1c0-.26.164-1.03.76-1.724.545-.636 1.492-1.256 3.16-1.275zM1.5 5.5a3 3 0 1 1 6 0 3 3 0 0 1-6 0zm3-2a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/>
                    </svg>
                    Voir les Producteurs
                </a>';
            })->asHtml()->onlyOnDetail(),

            // Purchase & Chargement Statistics (only on detail page for performance)
            Text::make('Total Purchase Weight (kg)', function() {
                // Calculate total weight of purchases from delegates
                $totalWeight = \Illuminate\Support\Facades\DB::table('purchase_items')
                    ->join('purchases', 'purchase_items.purchase_id', '=', 'purchases.id')
                    ->join('users', 'purchases.user_id', '=', 'users.id')
                    ->where('users.agribusiness_id', $this->id)
                    ->sum('purchase_items.weight');

                return number_format($totalWeight, 2);
            })->onlyOnDetail(),

            Text::make('Total Chargement Weight (kg)', function() {
                // Calculate total weight of chargement items
                $totalWeight = \Illuminate\Support\Facades\DB::table('chargement_items')
                    ->join('users', 'chargement_items.user_id', '=', 'users.id')
                    ->where('users.agribusiness_id', $this->id)
                    ->sum('chargement_items.weight');

                return number_format($totalWeight, 2);
            })->onlyOnDetail(),

            // Scoring Panel
            new Panel('Scoring Analytics', $this->scoringFields()),

        ];
    }

    /**
     * Get the scoring fields for the resource.
     *
     * @return array
     */
    protected function scoringFields()
    {
        $scoringData = $this->getScoringData();

        return [
            Text::make('Number of Transactions', function () use ($scoringData) {
                return $scoringData['number_of_transactions'] ?? 'Not calculated';
            })->onlyOnDetail(),

            Text::make('Transaction Days', function () use ($scoringData) {
                return $scoringData['number_of_transaction_days'] ?? 'Not calculated';
            })->onlyOnDetail(),

            Text::make('Active Days', function () use ($scoringData) {
                return $scoringData['number_of_active_days'] ?? 'Not calculated';
            })->onlyOnDetail(),

            Text::make('Impacted Farmers', function () use ($scoringData) {
                return $scoringData['number_of_impacted_farmers'] ?? 'Not calculated';
            })->onlyOnDetail(),

            Text::make('POS Cards', function () use ($scoringData) {
                return $scoringData['number_of_received_cards'] ?? 'Not calculated';
            })->onlyOnDetail(),

            Text::make('Push Payment Ratio', function () use ($scoringData) {
                if (isset($scoringData['push_payment_ratio'])) {
                    $ratio = $scoringData['push_payment_ratio'];
                    return $ratio['ratio'] . '% (Push: ' . number_format($ratio['push_amount']) . ' / Total: ' . number_format($ratio['total_amount']) . ')';
                }
                return 'Not calculated';
            })->onlyOnDetail(),

            Text::make('Total Amount', function () use ($scoringData) {
                return isset($scoringData['total_amount']) ? number_format($scoringData['total_amount']) . ' FCFA' : 'Not calculated';
            })->onlyOnDetail(),

            Text::make('Average Transaction', function () use ($scoringData) {
                return isset($scoringData['average_transaction_amount']) ? number_format($scoringData['average_transaction_amount']) . ' FCFA' : 'Not calculated';
            })->onlyOnDetail(),

            Text::make('First Transaction', function () use ($scoringData) {
                return isset($scoringData['first_transaction_date']) ? Carbon::parse($scoringData['first_transaction_date'])->format('d/m/Y') : 'No transactions';
            })->onlyOnDetail(),

            Text::make('Last Transaction', function () use ($scoringData) {
                return isset($scoringData['last_transaction_date']) ? Carbon::parse($scoringData['last_transaction_date'])->format('d/m/Y') : 'No transactions';
            })->onlyOnDetail(),

            Text::make('Last Calculated', function () use ($scoringData) {
                return isset($scoringData['calculated_at']) ? Carbon::parse($scoringData['calculated_at'])->diffForHumans() : 'Never';
            })->onlyOnDetail(),
        ];
    }

    /**
     * Get scoring data from Redis
     *
     * @return array
     */
    protected function getScoringData()
    {
        $redisKey = "scoring:coop:{$this->reference}";
        $data = Redis::get($redisKey);
        
        if ($data) {
            return json_decode($data, true);
        }
        
        return [];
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
            new \App\Nova\Cards\CooperativeScoring($this->resource),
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
        return [
            new \App\Nova\Actions\CalculateCooperativeScoring,
        ];
    }
}
