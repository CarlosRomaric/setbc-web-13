<?php

namespace App\Nova;

use Illuminate\Http\Request;
use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\DateTime;
use Laravel\Nova\Fields\BelongsTo;
use Laravel\Nova\Fields\Code;
use Laravel\Nova\Fields\Badge;
use Laravel\Nova\Http\Requests\NovaRequest;

class MonitoringActivity extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\MonitoringActivity::class;

    /**
     * The single value that should be used to represent the resource when being displayed.
     *
     * @var string
     */
    public static $title = 'activity_type';

    /**
     * The logical group associated with the resource.
     *
     * @var string
     */
    public static $group = 'Monitoring';

    /**
     * The columns that should be searched.
     *
     * @var array
     */
    public static $search = [
        'id',
        'activity_type',
        'departement',
    ];

    /**
     * Default ordering for the resource.
     *
     * @var array
     */
    public static $orderBy = [
        'created_at' => 'desc'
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
            ID::make(__('ID'), 'id')->sortable(),

            BelongsTo::make('User', 'user', User::class)
                ->sortable()
                ->searchable(),

            Text::make('Activity Type', 'activity_type')
                ->sortable()
                ->displayUsing(function ($value) {
                    $labels = [
                        'DELEGUE_LOGIN' => 'Connexion Délégué',
                        'BO_LOGIN' => 'Connexion BO',
                        'SYSTEM_PING' => 'Ping Système',
                        'SYNC_FARMERS' => 'Sync Producteurs',
                        'SYNC_PAYMENTS' => 'Sync Paiements',
                        'SYNC_SEALEDS' => 'Sync Scellés',
                        'PURCHASE_ONLINE' => 'Achat Online',
                        'PURCHASE_OFFLINE' => 'Achat Offline',
                        'PURCHASE_SMS' => 'Achat SMS',
                        'PENDING_PAYMENTS_VIEW' => 'Vue Paiements En Attente',
                        'PENDING_PAYMENTS_PAID' => 'Paiements Payés',
                        'RECHARGE_DELEGUE' => 'Rechargement Délégué',
                        'WITHDRAWAL_DELEGUE' => 'Retrait Délégué',
                        'RECHARGE_COOPERATIVE' => 'Rechargement Coopérative',
                        'RECHARGE_BANK' => 'Rechargement Banque',
                        'RECHARGE_POS' => 'Rechargement POS',
                        'CREATE_LOADING' => 'Création Chargement',
                        'LOAD_BAGS' => 'Chargement Sacs',
                        'FINISH_LOADING' => 'Fin Chargement',
                        'SEND_COMPLAINT' => 'Envoi Réclamation',
                        'PAYMENT_DEPOT_SALE' => 'Paiement Dépôt Vente',
                    ];
                    
                    return $labels[$value] ?? $value;
                }),

            Badge::make('Status')
                ->map([
                    'success' => 'success',
                    'failed' => 'danger',
                    'pending' => 'warning'
                ]),

            Text::make('Département', 'departement')
                ->sortable()
                ->hideFromIndex(),

            BelongsTo::make('Agribusiness', 'agribusiness', Agribusiness::class)
                ->nullable()
                ->hideFromIndex(),

            Text::make('IP Address', 'ip_address')
                ->hideFromIndex(),

            Code::make('Activity Input', 'activity_input')
                ->json()
                ->hideFromIndex()
                ->onlyOnDetail(),

            Code::make('Activity Output', 'activity_output')
                ->json()
                ->hideFromIndex()
                ->onlyOnDetail(),

            Text::make('User Agent', 'user_agent')
                ->hideFromIndex()
                ->hideFromDetail()
                ->displayUsing(function ($value) {
                    return $value ? substr($value, 0, 50) . '...' : null;
                }),

            DateTime::make('Created At', 'created_at')
                ->sortable()
                ->format('DD/MM/Y HH:mm:ss'),

            DateTime::make('Updated At', 'updated_at')
                ->hideFromIndex()
                ->format('DD/MM/Y HH:mm:ss'),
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
            new Filters\ActivityTypeFilter,
            new Filters\ActivityStatusFilter,
            new Filters\DepartementFilter,
            new Filters\DateFromFilter,
            new Filters\DateToFilter,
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

    /**
     * Build an "index" query for the given resource.
     *
     * @param  \Laravel\Nova\Http\Requests\NovaRequest  $request
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  string|null  $search
     * @param  array  $filters
     * @param  array  $orderings
     * @param  string  $withTrashed
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public static function buildIndexQuery(NovaRequest $request, $query, $search = null, array $filters = [], array $orderings = [], $withTrashed = \Laravel\Nova\TrashedStatus::DEFAULT)
    {
        // Apply custom JSON search if search term exists
        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                // Standard fields search
                $q->where('id', 'like', "%{$search}%")
                    ->orWhere('activity_type', 'like', "%{$search}%")
                    ->orWhere('departement', 'like', "%{$search}%");

                // Search in JSON fields using MSSQL syntax
                // MSSQL stores JSON as text, so we can use LIKE
                $q->orWhereRaw("CAST(activity_input AS NVARCHAR(MAX)) LIKE ?", ["%{$search}%"])
                    ->orWhereRaw("CAST(activity_output AS NVARCHAR(MAX)) LIKE ?", ["%{$search}%"]);

                // Search in related user
                $q->orWhereHas('user', function ($userQuery) use ($search) {
                    $userQuery->where('lastname', 'like', "%{$search}%")
                        ->orWhere('firstname', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            });
        }

        return parent::buildIndexQuery($request, $query, $search, $filters, $orderings, $withTrashed);
    }

    /**
     * Determine if the resource should be available for the given request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return bool
     */
    public static function availableForNavigation(Request $request)
    {
        return $request->user()->can('MONITORING LISTE');
    }
}
