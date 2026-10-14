<?php

namespace App\Nova\Filters;

use App\Models\Farmer;
use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

/**
 * Producteurs dont le pré-enregistrement (kyc '-2') et la carte (kyc '0'/'1')
 * coexistent au même numéro — voir Farmer::preRegistration() / cardFarmer().
 */
class FarmerPreRegistrationLink extends Filter
{
    public $component = 'select-filter';

    public $name = 'Pré-enregistrement / carte';

    public function apply(Request $request, $query, $value)
    {
        switch ($value) {
            case 'carte_avec_pre':
                return $query->whereIn('kyc', Farmer::KYC_CARTE)->whereHas('preRegistration');
            case 'carte_sans_pre':
                return $query->whereIn('kyc', Farmer::KYC_CARTE)->whereDoesntHave('preRegistration');
            case 'pre_avec_carte':
                return $query->where('kyc', '=', Farmer::KYC_PRE_ENREGISTRE)->whereHas('cardFarmer');
            case 'pre_sans_carte':
                return $query->where('kyc', '=', Farmer::KYC_PRE_ENREGISTRE)->whereDoesntHave('cardFarmer');
        }

        return $query;
    }

    public function options(Request $request)
    {
        return [
            'Carte avec pré-enregistrement' => 'carte_avec_pre',
            'Carte sans pré-enregistrement' => 'carte_sans_pre',
            'Pré-enregistré avec carte' => 'pre_avec_carte',
            'Pré-enregistré sans carte' => 'pre_sans_carte',
        ];
    }
}
