<?php

namespace App\Nova\Filters;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

/**
 * Filtrer les confirmations de numéro par état.
 *
 * ⚠️ La date limite est calculée en PHP puis passée en paramètre — jamais
 * « NOW() » ni « GETDATE() » dans la requête : ces fonctions n'ont pas le même nom
 * sur MySQL et sur SQL Server, et les écrire ici casserait sur l'un des deux
 * (même règle que OtpVerification::scopeStillValid()).
 */
class OtpVerificationState extends Filter
{
    public $component = 'select-filter';

    public $name = 'État de la confirmation';

    const VERIFIED = 'VERIFIED';
    const PENDING = 'PENDING';
    const EXPIRED = 'EXPIRED';

    public function apply(Request $request, $query, $value)
    {
        $now = Carbon::now();

        if ($value === self::VERIFIED) {
            return $query->whereNotNull('verified_at');
        }

        if ($value === self::PENDING) {
            return $query->whereNull('verified_at')->where('expires_at', '>', $now);
        }

        if ($value === self::EXPIRED) {
            return $query->whereNull('verified_at')->where('expires_at', '<=', $now);
        }

        return $query;
    }

    public function options(Request $request)
    {
        return [
            'Confirmé' => self::VERIFIED,
            'En attente' => self::PENDING,
            'Expiré sans confirmation' => self::EXPIRED,
        ];
    }
}
