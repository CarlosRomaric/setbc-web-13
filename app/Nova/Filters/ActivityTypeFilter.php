<?php

namespace App\Nova\Filters;

use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

class ActivityTypeFilter extends Filter
{
    /**
     * The filter's component.
     *
     * @var string
     */
    public $component = 'select-filter';

    /**
     * Apply the filter to the given query.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  mixed  $value
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function apply(Request $request, $query, $value)
    {
        return $query->where('activity_type', $value);
    }

    /**
     * Get the filter's available options.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array
     */
    public function options(Request $request)
    {
        return [
            'Connexion Délégué' => 'DELEGUE_LOGIN',
            'Connexion BO' => 'BO_LOGIN',
            'Ping Système' => 'SYSTEM_PING',
            'Sync Producteurs' => 'SYNC_FARMERS',
            'Sync Paiements' => 'SYNC_PAYMENTS',
            'Sync Scellés' => 'SYNC_SEALEDS',
            'Achat Online' => 'PURCHASE_ONLINE',
            'Achat Offline' => 'PURCHASE_OFFLINE',
            'Achat SMS' => 'PURCHASE_SMS',
            'Vue Paiements En Attente' => 'PENDING_PAYMENTS_VIEW',
            'Paiements Payés' => 'PENDING_PAYMENTS_PAID',
            'Rechargement Délégué' => 'RECHARGE_DELEGUE',
            'Retrait Délégué' => 'WITHDRAWAL_DELEGUE',
            'Rechargement Coopérative' => 'RECHARGE_COOPERATIVE',
            'Rechargement Banque' => 'RECHARGE_BANK',
            'Rechargement POS' => 'RECHARGE_POS',
            'Création Chargement' => 'CREATE_LOADING',
            'Chargement Sacs' => 'LOAD_BAGS',
            'Fin Chargement' => 'FINISH_LOADING',
            'Envoi Réclamation' => 'SEND_COMPLAINT',
            'Paiement Dépôt Vente' => 'PAYMENT_DEPOT_SALE',
        ];
    }
}
