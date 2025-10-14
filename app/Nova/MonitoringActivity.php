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
                        'SCAN_SEALED' => 'Scan Scellé',
                        'REPLAY_SUCCESS' => 'Rejeu Réussi',
                        'REPLAY_FAILED' => 'Rejeu Échoué',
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

            Text::make('Related Purchase', function () {
                // Only fetch purchase when viewing detail page
                // This prevents performance issues from loading purchases for all activities
                $purchase = $this->findPurchase();

                if (!$purchase) {
                    return '<span style="color: #999;">N/A</span>';
                }

                $url = '/admin/resources/purchases/' . $purchase->id;

                return '<a href="' . $url . '" class="no-underline dim" style="color: #3b82f6; font-weight: 500;">' .
                       'Purchase #' . $purchase->reference .
                       '</a>';
            })->asHtml()->onlyOnDetail(),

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
            new Filters\ActivityPathFilter,
            new Filters\ActivitySealedNumberFilter,
            new Filters\ActivityMethodFilter,
            new Filters\ActivityOriginFilter,
            new Filters\ActivityFarmerIdFilter,
            new Filters\ActivityUserIdFilter,
            new Filters\ActivityDeviceSerialFilter,
            new Filters\ActivityAmountPushFilter,
            new Filters\ActivityAmountPushValueFilter,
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
            (new Actions\ReplayFailedPurchaseActivity)
                ->canSee(function ($request) {
                    // Only show for failed activities
                    return $request instanceof \Laravel\Nova\Http\Requests\NovaRequest;
                })
                ->canRun(function ($request, $model) {
                    // Only allow running on failed activities
                    return $model->status === 'failed';
                })
                ->confirmText('This will delete the Redis duplicate prevention key and retry the purchase. Are you sure?')
                ->confirmButtonText('Replay Purchase')
                ->cancelButtonText('Cancel'),

            (new Actions\ExportActivitiesToJson)
                ->confirmText('Export selected activities to JSON file?')
                ->confirmButtonText('Export')
                ->cancelButtonText('Cancel'),
        ];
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
