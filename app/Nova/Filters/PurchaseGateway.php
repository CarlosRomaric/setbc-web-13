<?php

namespace App\Nova\Filters;

use App\Models\Purchase;
use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

/**
 * Séparer les achats réglés vers un compte MOBILE MONEY de ceux réglés sur la
 * carte PUSH.
 *
 * ⚠️ « Direct » ne se filtre PAS avec « gateway = 'DIRECT' » : un achat direct
 * n'envoie aucune valeur, la colonne reste NULL. Tout ce qui n'est pas
 * « MOBILE MONEY » — NULL compris, donc tout l'historique antérieur à cette
 * fonctionnalité — est un achat direct. Les deux scopes du modèle portent déjà
 * cette règle : on les réutilise plutôt que de la réécrire ici.
 */
class PurchaseGateway extends Filter
{
    public $component = 'select-filter';

    public $name = 'Canal de paiement';

    const MOBILE_MONEY = 'MOBILE_MONEY';
    const DIRECT = 'DIRECT';

    public function apply(Request $request, $query, $value)
    {
        if ($value === self::MOBILE_MONEY) {
            return $query->paidByMobileMoney();
        }

        if ($value === self::DIRECT) {
            return $query->paidByPush();
        }

        return $query;
    }

    public function options(Request $request)
    {
        return [
            Purchase::LABEL_MOBILE_MONEY => self::MOBILE_MONEY,
            Purchase::LABEL_DIRECT => self::DIRECT,
        ];
    }
}
