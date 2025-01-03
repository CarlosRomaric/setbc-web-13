<?php

namespace App\Nova;

use Laravel\Nova\Fields\ID;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Fields\DateTime;
use Illuminate\Http\Request;
use Laravel\Nova\Resource;

class DashboardLogs extends Resource
{
    /**
     * The model the resource corresponds to.
     *
     * @var string
     */
    public static $model = \App\Models\Dashboard::class;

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
    public static $search = [
        'id',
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
            Text::make(__('Demande Cooperative'), 'DemandeCooperative')->sortable(),
            Text::make(__('Demande Delegue'), 'DemandeDelegue')->sortable(),
            Text::make(__('New Rechargement'), 'NewRechargement')->sortable(),
            Text::make(__('New Purchases'), 'NewPurchases')->sortable(),
            Text::make(__('Purchase Sum'), 'PurchaseSum')->sortable(),
            Text::make(__('Sum Rechargement'), 'SumRechargement')->sortable(),
            Text::make(__('Rechargement Bank'), 'RechargementBank')->sortable(),
            Text::make(__('Paiement Failed'), 'PaiementFailed')->sortable(),
            Text::make(__('Nombre Rechargement Banque'), 'NombreRechargementBanque')->sortable(),
            Text::make(__('Nombre Rechargement POS'), 'NombreRechargementPOS')->sortable(),
            Text::make(__('Nombre Rechargement Banque Valides'), 'NombreRechargementBanqueValides')->sortable(),
            Text::make(__('Montant Recharge Bank'), 'MontantRechargeBank')->sortable(),
            Text::make(__('Montant Recharge POS'), 'MontantRechargePOS')->sortable(),
            Text::make(__('Producteurs Transactes'), 'ProducteursTransactes')->sortable(),
            Text::make(__('Cooperatives Transactes'), 'CooperativesTransactes')->sortable(),
            Text::make(__('Montant Especes'), 'MontantEspeces')->sortable(),
            DateTime::make(__('Created At'), 'created_at')->sortable(),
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
        return [];
    }
}
