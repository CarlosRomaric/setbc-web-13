<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Year;
use Illuminate\Http\JsonResponse;

/**
 * ============================================================================
 *  NOMBRE DE PAIEMENTS EN ATTENTE, POUR L'APPLICATION MOBILE
 * ============================================================================
 *
 *   GET /api/v1/pending-payments
 *
 * Renvoie la valeur stockée dans years.pending_payments_count pour chaque
 * campagne EN COURS (state = 1 : cacao et café peuvent l'être en même temps),
 * plus le total.
 *
 * ⚠️ « where('state', 1) » et non « Year::enCours() » : comme tout API\*, le
 * terrain voit la campagne réellement en cours (voir App\Models\Year).
 */
class PendingPaymentController extends Controller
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
            ->get(['id', 'name', 'speculation_id', 'pending_payments_count']);

        $data = $years->map(function (Year $year) {
            return [
                'year_id' => $year->id,
                'year_name' => $year->name,
                'speculation' => optional($year->speculation)->speculation_name,
                'pending_payments_count' => (int) $year->pending_payments_count,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => [
                'total' => $data->sum('pending_payments_count'),
                'campaigns' => $data,
            ],
            'message' => 'Nombre de paiements en attente.',
            'meta' => [],
        ], 200);
    }
}
