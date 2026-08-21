<?php

namespace App\Nova\Filters;

use App\Models\FarmerPayout;
use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

/**
 * Filtrer les paiements par canal de transfert : l'agrégateur Mobile Money
 * (MOOV / MTN / ORANGE) ou Wave, qui suit son propre chemin chez Panelys.
 */
class FarmerPayoutGateway extends Filter
{
    public $component = 'select-filter';

    public $name = 'Canal de transfert';

    public function apply(Request $request, $query, $value)
    {
        return $query->where('gateway', '=', $value);
    }

    public function options(Request $request)
    {
        return [
            'Mobile Money' => FarmerPayout::GATEWAY_MOBILE_MONEY,
            'Wave' => FarmerPayout::GATEWAY_WAVE,
        ];
    }
}
