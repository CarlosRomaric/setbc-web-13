<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Fee;
use Illuminate\Http\JsonResponse;

/**
 * ============================================================================
 *  LES FRAIS, POUR L'APPLICATION MOBILE
 * ============================================================================
 *
 *   GET /api/v1/fees
 *
 * Renvoie le barème en vigueur : le TAUX de frais d'un règlement Mobile Money et
 * celui d'un règlement sur la carte push, tous deux en POURCENTAGE (1 = 1 %,
 * 20 = 20 %). C'est le mobile qui applique le taux au montant de l'achat.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI LE BARÈME ENTIER, ET PAS UN CALCUL PAR ACHAT ?
 * ----------------------------------------------------------------------------
 *
 * Parce que le délégué travaille EN BROUSSE, où le réseau est l'exception. S'il
 * fallait un appel serveur pour afficher les frais, l'information disparaîtrait
 * exactement là où elle est le plus utile. Le mobile récupère donc le barème à la
 * synchronisation, le garde, et l'affiche hors ligne.
 *
 * Le champ « version » lui évite de le retélécharger pour rien : il le conserve
 * avec sa copie, et si l'empreinte n'a pas changé, il n'a rien à faire.
 *
 * ⚠️ Ces frais sont INFORMATIFS : on les affiche, on ne retranche rien du montant
 * versé au producteur.
 */
class FeeController extends Controller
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

    public function index(): JsonResponse
    {
        $fee = Fee::current();

        // Aucun barème saisi. Ce n'est PAS une erreur : on répond 200 avec data à
        // null, pour que le mobile masque simplement la ligne « frais » plutôt que
        // d'afficher une erreur au délégué — ou, pire, « 0 % », qui affirmerait que
        // le règlement est gratuit et que le producteur croirait.
        if ($fee === null) {
            return response()->json([
                'success' => true,
                'data' => null,
                'message' => 'Aucun barème de frais défini.',
                'meta' => [],
            ], 200);
        }

        return response()->json([
            'success' => true,
            // Deux TAUX, exprimés en pourcentage : 1 signifie 1 %, 20 signifie
            // 20 %. Il n'y a donc aucune devise à transmettre — c'est au mobile
            // d'appliquer le taux au montant de l'achat qu'il est seul à connaître.
            'data' => [
                'fees_mobile_money' => (int) $fee->fees_mobile_money,
                'fees_push' => (int) $fee->fees_push,
            ],
            'message' => 'Barème des frais.',
            'meta' => [
                // À conserver côté mobile : tant qu'elle ne change pas, la copie
                // locale est à jour.
                'version' => $fee->version(),
            ],
        ], 200);
    }
}
