<?php

namespace App\Nova\Filters;

use App\Models\FarmerPayout;
use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

/**
 * Filtrer les paiements Mobile Money par état.
 *
 * Les états qui DEMANDENT UNE ACTION sont en tête de liste (à relancer, en échec,
 * sans confirmation) : c'est pour eux qu'on ouvre cet écran, pas pour les payés.
 */
class FarmerPayoutState extends Filter
{
    public $component = 'select-filter';

    public $name = 'État du paiement';

    public function apply(Request $request, $query, $value)
    {
        return $query->where('state', '=', $value);
    }

    public function options(Request $request)
    {
        // Libellé => valeur (Nova attend ce sens pour un select-filter).
        return [
            'Dépôt fait — transfert à relancer' => FarmerPayout::STATE_PARTIAL,
            'Transfert en échec' => FarmerPayout::STATE_PAYOUT_FAILED,
            'Échec du dépôt' => FarmerPayout::STATE_DEPOSIT_FAILED,
            'Sans confirmation — à vérifier' => FarmerPayout::STATE_STALE,
            'Règlement en cours' => FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT,
            'Envoyée — réponse Panelys attendue' => FarmerPayout::STATE_SENT,
            'Brouillon' => FarmerPayout::STATE_DRAFT,
            'Payé' => FarmerPayout::STATE_PAID,
        ];
    }
}
