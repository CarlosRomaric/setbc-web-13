<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\API\FarmerPayoutCreateRequest;
use App\Http\Resources\FarmerPayoutResource;
use App\Models\Farmer;
use App\Models\FarmerPayout;
use App\Services\PanelysPushClient;
use App\Support\InteroperabiliteAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FarmerPayoutController extends Controller
{
    /**
     * FarmerPayoutController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * Historique paginé des paiements producteurs.
     *
     * @param Request $request
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $delegueId = $user->isPartner() ? $request->get('delegue_id') : $user->id;

        $query = FarmerPayout::query()->with('farmer')->orderByDesc('created_at');

        if ($delegueId) {
            $query->forDelegue($delegueId);
        }

        $payouts = $query->paginate($request->get('perPage', 25));

        return FarmerPayoutResource::collection($payouts)->additional([
            'success' => true,
            'message' => 'Historique des paiements producteurs retourné avec succès.',
        ]);
    }

    /**
     * Crée l'opération locale puis appelle Panelys (dépôt + transfert mobile money).
     *
     * @param FarmerPayoutCreateRequest $request
     * @param PanelysPushClient $client
     * @return JsonResponse
     */
    public function store(FarmerPayoutCreateRequest $request, PanelysPushClient $client)
    {
        $user = $request->user();

        // Coopérative fermée à l'interopérabilité : refus avant toute écriture.
        // retry() n'est PAS concerné (voir InteroperabiliteAccess).
        if (! InteroperabiliteAccess::autorise($user)) {
            return InteroperabiliteAccess::refus();
        }

        $farmer = Farmer::where('identifier', $request->get('matricule'))->first();

        $attributes = [
            'farmer_id' => $farmer->id,
            'matricule' => $farmer->identifier,
            'delegue_id' => $user->id,
            'sender_number' => FarmerPayout::normalizeSenderNumber($request->get('sender_number') ?: $user->phone),
            'pos_id' => (int) $request->get('pos_id'),
            'deposit_amount' => (int) $request->get('deposit_amount'),
            'payout_amount' => (int) $request->get('payout_amount'),
            'receiver_prefix' => $request->get('receiver_prefix') ?: '225',
            'receiver_reference' => $request->get('receiver_reference'),
            'gateway' => $request->get('gateway') ?: FarmerPayout::GATEWAY_MOBILE_MONEY,
            'transaction_reason' => $request->get('transaction_reason'),
        ];

        // Idempotence : une opération identique restée sans réponse (DRAFT/SENT)
        // est ré-émise avec la MÊME partner_reference, jamais régénérée.
        $payout = FarmerPayout::whereIn('state', [FarmerPayout::STATE_DRAFT, FarmerPayout::STATE_SENT])
            ->where('delegue_id', $user->id)
            ->where('matricule', $attributes['matricule'])
            ->where('deposit_amount', $attributes['deposit_amount'])
            ->where('payout_amount', $attributes['payout_amount'])
            ->where('receiver_reference', $attributes['receiver_reference'])
            ->first();

        if (!$payout) {
            $payout = new FarmerPayout($attributes);
            $payout->partner_reference = FarmerPayout::generatePartnerReference();
            $payout->state = FarmerPayout::STATE_DRAFT;
            $payout->save();
        }

        $payout->state = FarmerPayout::STATE_SENT;
        $payout->sent_at = $payout->sent_at ?: now();
        $payout->attempts = $payout->attempts + 1;
        $payout->save();

        $result = $client->depositWithMomoPayout($payout->toApiPayload());

        $payout->applyOperationResult($result);
        $payout->save();

        return $this->operationResponse($payout, $result);
    }

    /**
     * État courant d'une opération ; rafraîchit via check-status si le transfert
     * est en cours de règlement et que la dernière vérification date de plus de 30 s.
     *
     * @param Request $request
     * @param PanelysPushClient $client
     * @param int $id
     * @return JsonResponse
     */
    public function show(Request $request, PanelysPushClient $client, $id)
    {
        $payout = FarmerPayout::with('farmer')->find($id);

        if (!$payout) {
            return response()->json([
                'success' => false,
                'message' => 'Opération de paiement introuvable.',
            ], 404);
        }

        if ($forbidden = $this->forbiddenResponse($request, $payout)) {
            return $forbidden;
        }

        if ($payout->needsStatusRefresh()) {
            $result = $client->checkPayoutStatus($payout->payout_reference);
            $payout->applyCheckStatusResult($result);
            $payout->save();
        }

        return response()->json([
            'success' => true,
            'message' => $payout->stateLabel(),
            'data' => new FarmerPayoutResource($payout),
        ], 200);
    }

    /**
     * Relance UNIQUEMENT le volet transfert mobile money, avec la même
     * partner_reference que l'opération d'origine.
     *
     * @param Request $request
     * @param PanelysPushClient $client
     * @param int $id
     * @return JsonResponse
     */
    public function retry(Request $request, PanelysPushClient $client, $id)
    {
        $payout = FarmerPayout::with('farmer')->find($id);

        if (!$payout) {
            return response()->json([
                'success' => false,
                'message' => 'Opération de paiement introuvable.',
            ], 404);
        }

        if ($forbidden = $this->forbiddenResponse($request, $payout)) {
            return $forbidden;
        }

        // ⚠️ Push n'a pas encore livré /api/partner/momo-payout/retry : tant que le
        // réglage est faux, la relance répondrait 404 côté Panelys. On le dit au
        // mobile dans la forme qu'il connaît déjà (409 + message).
        if (! config('producer-payout.retry_enabled')) {
            return response()->json([
                'success' => false,
                'message' => FarmerPayout::MESSAGE_RELANCE_INDISPONIBLE,
                'data' => new FarmerPayoutResource($payout),
            ], 409);
        }

        if (!$payout->canRetryPayout()) {
            return response()->json([
                'success' => false,
                'message' => 'Seules les opérations en succès partiel ou en échec de transfert peuvent être relancées.',
                'data' => new FarmerPayoutResource($payout),
            ], 400);
        }

        $payout->attempts = $payout->attempts + 1;
        $payout->save();

        $result = $client->retryPayout($payout->toApiPayload());

        $payout->applyOperationResult($result);
        $payout->save();

        return $this->operationResponse($payout, $result);
    }

    /**
     * @param Request $request
     * @param FarmerPayout $payout
     * @return JsonResponse|null
     */
    private function forbiddenResponse(Request $request, FarmerPayout $payout)
    {
        $user = $request->user();

        if ((string) $payout->delegue_id === (string) $user->id || $user->isPartner()) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Accès non autorisé.',
        ], 403);
    }

    /**
     * Enveloppe de réponse après un appel depositWithMomoPayout / retry :
     * success = l'argent du dépôt est sécurisé côté Panelys.
     *
     * @param FarmerPayout $payout
     * @param array $result
     * @return JsonResponse
     */
    private function operationResponse(FarmerPayout $payout, array $result)
    {
        $resource = new FarmerPayoutResource($payout->load('farmer'));

        if ($result['network_error']) {
            return response()->json([
                'success' => false,
                'message' => "Impossible de joindre Panelys, résultat inconnu. Relancez l'opération : la même référence ({$payout->partner_reference}) sera réutilisée, aucun double paiement possible.",
                'data' => $resource,
            ], 202);
        }

        if ($result['code'] === FarmerPayout::PANELYS_CODE_DUPLICATE_REFERENCE) {
            return response()->json([
                'success' => false,
                'message' => 'Cette référence a déjà été traitée par Panelys. Rapprochez-vous du support pour confirmer l\'état du paiement.',
                'data' => $resource,
            ], 409);
        }

        switch ($payout->state) {
            case FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT:
                return response()->json([
                    'success' => true,
                    'message' => 'Dépôt effectué et transfert Mobile Money initié. Le règlement est en cours de confirmation.',
                    'data' => $resource,
                ], 200);

            case FarmerPayout::STATE_PARTIAL:
                return response()->json([
                    'success' => true,
                    'message' => "Dépôt effectué, mais le transfert Mobile Money n'a pas pu être initié. Vous pouvez le relancer.",
                    'data' => $resource,
                ], 200);

            case FarmerPayout::STATE_PAYOUT_FAILED:
                return response()->json([
                    'success' => true,
                    'message' => 'Dépôt effectué, mais le transfert Mobile Money est en échec.',
                    'data' => $resource,
                ], 200);

            default:
                return response()->json([
                    'success' => false,
                    'message' => $payout->panelys_message ?: 'Le dépôt a échoué.',
                    'data' => $resource,
                ], 400);
        }
    }
}
