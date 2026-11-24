<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Year;
use Illuminate\Http\JsonResponse;

/**
 * ============================================================================
 *  LIMITE DE PAIEMENTS EN ATTENTE, POUR L'APPLICATION MOBILE
 * ============================================================================
 *
 *   GET /api/v1/pending-payment-limits
 *
 * Pour chaque campagne EN COURS (state = 1 : cacao et café peuvent l'être en
 * même temps), la limite de paiements en attente fixée par l'administrateur,
 * que l'application mobile ne doit pas dépasser :
 *
 *   null  -> pas de limite pour cette campagne ;
 *   0     -> aucun paiement en attente autorisé ;
 *   N > 0 -> au plus N paiements en attente.
 *
 * Pas de total : additionner la limite cacao et la limite café n'a pas de
 * sens, chaque limite s'applique à sa campagne.
 *
 * ⚠️ « where('state', 1) » et non « Year::enCours() » : comme tout API\*, le
 * terrain voit la campagne réellement en cours (voir App\Models\Year).
 *
 * ⚠️ C'est l'application mobile qui applique la limite : le serveur la
 * fournit, il ne refuse aujourd'hui aucun paiement au-delà.
 *
 * ----------------------------------------------------------------------------
 *  MYSQL EN LOCAL, SQL SERVER EN QUALITÉ ET EN PRODUCTION
 * ----------------------------------------------------------------------------
 *
 * Uniquement du Query Builder, avec des paramètres liés. Le pilote sqlsrv
 * renvoie les nombres sous forme de CHAÎNES (« "10" ») là où MySQL renvoie
 * des entiers : d'où le (int), appliqué seulement quand la valeur n'est pas
 * NULL — sinon « pas de limite » deviendrait 0, qui bloque tout.
 *
 * Rapidité : deux requêtes sur deux petites tables (years, speculations),
 * colonnes ciblées, spéculation chargée d'un coup (pas de N+1).
 */
class PendingPaymentLimitController extends Controller
{
    /**
     * ⚠️ SÉCURITÉ DE L'ENDPOINT : le groupe « v1/ » de routes/api.php ne porte
     * aucun middleware d'authentification.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function index(): JsonResponse
    {
        $years = Year::with('speculation:id,speculation_name')
            ->where('state', 1)
            ->get(['id', 'name', 'speculation_id', 'pending_payments_limit']);

        $campagnes = $years->map(function (Year $year) {
            return [
                'year_id' => $year->id,
                'year_name' => $year->name,
                'speculation' => optional($year->speculation)->speculation_name,
                'pending_payments_limit' => $year->pending_payments_limit === null
                    ? null
                    : (int) $year->pending_payments_limit,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => [
                'campaigns' => $campagnes,
            ],
            'message' => 'Limites de paiements en attente.',
            'meta' => [],
        ], 200);
    }
}
