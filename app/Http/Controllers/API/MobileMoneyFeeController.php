<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\MobileMoneyFee;
use App\Models\Purchase;
use App\Services\MobileMoney\FeeCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ============================================================================
 *  LES FRAIS MOBILE MONEY, POUR L'APPLICATION MOBILE
 * ============================================================================
 *
 * Deux portes, et elles ne servent pas à la même chose :
 *
 *   GET /api/v1/mobile-money/fees        -> TOUTE la grille, à télécharger une
 *                                           fois et à garder en local.
 *   GET /api/v1/mobile-money/fees/quote  -> les frais d'UN montant précis,
 *                                           calculés par le serveur.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI LA GRILLE ENTIÈRE, ET PAS SEULEMENT LE CALCUL ?
 * ----------------------------------------------------------------------------
 *
 * Parce que le délégué travaille EN BROUSSE, où le réseau est l'exception. S'il
 * fallait un appel serveur pour afficher les frais, l'information disparaîtrait
 * exactement là où elle est le plus utile. Le mobile télécharge donc la grille à
 * la synchronisation, la garde, et fait le calcul lui-même hors ligne.
 *
 * Le champ « version » lui évite de la retélécharger pour rien : il la conserve
 * avec sa copie, la renvoie à la synchro suivante, et si elle n'a pas changé il
 * n'a rien à faire.
 *
 * « quote » reste utile quand le réseau est là : c'est le serveur qui fait foi,
 * et cela permet de vérifier que les deux calculs concordent.
 *
 * ⚠️ Ces frais sont INFORMATIFS : on les affiche, on ne retranche rien.
 */
class MobileMoneyFeeController extends Controller
{
    /**
     * ⚠️ CETTE LIGNE EST LA SÉCURITÉ DE L'ENDPOINT, NE LA SUPPRIMEZ PAS.
     *
     * Dans routes/api.php, le groupe « v1/ » ne porte AUCUN middleware
     * d'authentification : chaque contrôleur doit le déclarer lui-même. L'oublier
     * ne provoque aucune erreur — l'endpoint devient simplement public. Voir le
     * même avertissement, en plus détaillé, dans MobileMoneyOtpController.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    // ------------------------------------------------------------------------
    // LA GRILLE COMPLÈTE
    // ------------------------------------------------------------------------

    public function index(FeeCalculator $calculator): JsonResponse
    {
        $rules = $calculator->grid()->map(function (MobileMoneyFee $fee) {
            return [
                'id' => $fee->id,
                'operator' => $fee->operator,
                'kind' => $fee->kind,
                'min_amount' => (int) $fee->min_amount,
                'max_amount' => $fee->max_amount === null ? null : (int) $fee->max_amount,
                'fixed_amount' => (int) $fee->fixed_amount,
                // Un POURCENTAGE (1.5 = 1,5 %), pas une fraction. Le mobile doit
                // donc diviser par 100 s'il refait le calcul de son côté.
                'percent_rate' => (float) $fee->percent_rate,
                'min_fee' => $fee->min_fee === null ? null : (int) $fee->min_fee,
                'max_fee' => $fee->max_fee === null ? null : (int) $fee->max_fee,
                'label' => $fee->label,
                // Le tarif déjà mis en toutes lettres : le mobile peut l'afficher
                // sans rien recalculer.
                'formula' => $fee->formula_label,
                'range' => $fee->range_label,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => $rules,
            'message' => 'Grille des frais Mobile Money.',
            'meta' => [
                // À conserver côté mobile : tant qu'elle ne change pas, la copie
                // locale est à jour.
                'version' => $calculator->version(),
                'currency' => config('mobile-money.currency', 'XOF'),
                'operators' => config('mobile-money.operators', []),
            ],
        ], 200);
    }

    // ------------------------------------------------------------------------
    // LES FRAIS D'UN MONTANT
    // ------------------------------------------------------------------------

    /**
     * GET /api/v1/mobile-money/fees/quote?amount=25000&operator=ORANGE
     * GET /api/v1/mobile-money/fees/quote?amount=25000&phone=0700000001
     *
     * L'opérateur peut être donné explicitement OU déduit du numéro : le mobile
     * connaît toujours le numéro saisi par le délégué, rarement l'opérateur. La
     * déduction s'appuie sur les préfixes de Purchase (07/05/01), source unique.
     */
    public function quote(Request $request, FeeCalculator $calculator): JsonResponse
    {
        $data = $request->validate([
            'amount' => 'required|integer|min:0',
            'operator' => 'nullable|string|in:' . implode(',', array_keys(config('mobile-money.operators', []))),
            'phone' => 'nullable|string|max:20',
        ], [
            'amount.required' => 'Le montant est obligatoire.',
            'amount.integer' => 'Le montant doit être un nombre entier de francs.',
            'operator.in' => "Cet opérateur n'est pas reconnu.",
        ]);

        // L'opérateur explicite l'emporte ; sinon on le déduit du numéro ; sinon
        // on reste sur null, et seules les règles générales s'appliqueront.
        $operator = $data['operator'] ?? Purchase::operatorForPhone($data['phone'] ?? null);

        $quote = $calculator->quote((int) $data['amount'], $operator);

        // Aucune règle ne couvre ce montant. Ce n'est PAS une erreur : la grille
        // peut être incomplète, ou pas encore saisie. On répond 200 avec data à
        // null, pour que le mobile masque simplement la ligne « frais » plutôt que
        // d'afficher une erreur au délégué — ou, pire, « 0 F » inventé.
        if ($quote === null) {
            return response()->json([
                'success' => true,
                'data' => null,
                'message' => 'Aucun frais défini pour ce montant.',
                'meta' => [
                    'operator' => $operator,
                    'version' => $calculator->version(),
                ],
            ], 200);
        }

        return response()->json([
            'success' => true,
            'data' => $quote->toArray(),
            'message' => 'Frais Mobile Money.',
            'meta' => [
                'version' => $calculator->version(),
            ],
        ], 200);
    }
}
