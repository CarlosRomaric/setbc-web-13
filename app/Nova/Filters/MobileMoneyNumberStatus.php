<?php

namespace App\Nova\Filters;

use App\Models\FarmerMobileMoneyNumber;
use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

/**
 * Ne garder que les numéros actifs, ou au contraire l'historique des anciens.
 */
class MobileMoneyNumberStatus extends Filter
{
    public $component = 'select-filter';

    public $name = 'Statut du numéro';

    public function apply(Request $request, $query, $value)
    {
        return $query->where('status', '=', $value);
    }

    public function options(Request $request)
    {
        return [
            'Actif' => FarmerMobileMoneyNumber::STATUS_ACTIVE,
            'Ancien' => FarmerMobileMoneyNumber::STATUS_INACTIVE,
        ];
    }
}
