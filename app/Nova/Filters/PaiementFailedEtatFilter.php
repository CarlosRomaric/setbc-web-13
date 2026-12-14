<?php

namespace App\Nova\Filters;

use App\Models\PaiementFailed;
use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

/**
 * Separe les paiements REFUSES par Push (a relancer) de ceux dont Push n'a pas
 * encore donne le sort (en verification, relance bloquee). Les deux sont IMPAYE
 * en base : sans ce filtre, l'operateur les confond.
 */
class PaiementFailedEtatFilter extends Filter
{
    public $component = 'select-filter';

    public $name = 'Etat du paiement';

    public function apply(Request $request, $query, $value)
    {
        switch ($value) {
            case PaiementFailed::ETAT_ECHEC:
                return $query->where('status', 'IMPAYE')->where('pending_verification', false);
            case PaiementFailed::ETAT_VERIFICATION:
                return $query->where('status', 'IMPAYE')->where('pending_verification', true);
            case PaiementFailed::ETAT_PAYE:
                return $query->where('status', 'PAYE');
        }

        return $query;
    }

    public function options(Request $request)
    {
        return array_flip(PaiementFailed::LIBELLES_ETAT);
    }
}
