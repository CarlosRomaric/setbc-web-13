<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\ProducerPayoutStatus;
use App\Services\PanelysPushClient;
use App\Support\InteroperabiliteAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * ============================================================================
 *  LE PAIEMENT PRODUCTEUR, POUR L'APPLICATION MOBILE
 * ============================================================================
 *
 *   GET /api/v1/producer-payout-status
 *
 * Répond à deux questions que le délégué se pose avant de saisir un versement :
 *
 *   payment_open -> le paiement producteur est-il ouvert ?
 *   operators[]  -> par quel opérateur Mobile Money puis-je payer ?
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI L'ÉTAT ENTIER, ET PAS UNE VÉRIFICATION PAR VERSEMENT
 * ----------------------------------------------------------------------------
 *
 * Parce que le délégué travaille EN BROUSSE, où le réseau est l'exception. S'il
 * fallait un appel serveur au moment de valider, l'information manquerait
 * exactement là où elle sert. Le mobile récupère donc l'état à la synchronisation,
 * le garde, et grise l'opérateur indisponible hors ligne.
 *
 * Le champ « version » lui évite de le retélécharger pour rien : il le conserve
 * avec sa copie, et si l'empreinte n'a pas changé, il n'a rien à faire. Même
 * principe que FeeController.
 *
 * ----------------------------------------------------------------------------
 *  CE N'EST PAS UN CONTRÔLE DE SÉCURITÉ
 * ----------------------------------------------------------------------------
 *
 * Ce que renvoie cet endpoint sert à PRÉVENIR le délégué, pas à autoriser le
 * versement. Le vrai refus est prononcé par Push au moment du dépôt, et c'est
 * très bien ainsi : entre la synchronisation et la saisie, Panelys a pu fermer
 * le service.
 */
class ProducerPayoutStatusController extends Controller
{
    /**
     * ⚠️ CETTE LIGNE EST LA SÉCURITÉ DE L'ENDPOINT, NE LA SUPPRIMEZ PAS.
     *
     * Dans routes/api.php, le groupe « v1/ » ne porte AUCUN middleware
     * d'authentification : chaque contrôleur doit le déclarer lui-même. L'oublier
     * ne provoque aucune erreur — l'endpoint devient simplement public.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function index(Request $request, PanelysPushClient $pushClient): JsonResponse
    {
        /**
         * La coopérative du délégué a-t-elle accès à l'achat Mobile Money ?
         *
         * Dans « meta » et pas dans « data » : data vaut null quand l'état Push
         * est inconnu, et le mobile lit ce null comme « je ne sais pas ». L'accès
         * de la coopérative, lui, est toujours connu : il doit arriver dans les
         * deux cas, au même endroit.
         *
         * parcours : INTEROPERABILITE ou DIRECT — l'écran vers lequel le mobile
         * oriente l'achat, sans rien recalculer.
         */
        $interoperabilite = [
            'cooperative_ouverte' => InteroperabiliteAccess::autorise($request->user()),
            'parcours' => InteroperabiliteAccess::parcours($request->user()),
        ];

        $serviceCode = ProducerPayoutStatus::serviceCode();
        $status = ProducerPayoutStatus::current($serviceCode);

        // Rien en base, ou copie trop vieille : on va relire la source. La livraison
        // webhook de Push ne demande aucun accusé de réception, on ne peut donc pas
        // supposer qu'un silence prolongé signifie « rien n'a changé ».
        if ($status === null || $status->isStale()) {
            $this->reconcile($pushClient);
            $status = ProducerPayoutStatus::current($serviceCode);
        }

        $snapshot = ProducerPayoutStatus::snapshotForApi($serviceCode);

        // Toujours rien : Push ne nous a jamais rien dit ET la relecture a échoué.
        //
        // On répond 200 avec data à null, et surtout PAS payment_open = false : ce
        // serait AFFIRMER que le paiement est fermé alors qu'on n'en sait rien, et
        // le délégué renoncerait à des versements parfaitement valides. Null dit
        // « je ne sais pas », et le mobile s'abstient de conclure.
        if ($snapshot === null) {
            return response()->json([
                'success' => true,
                'data' => null,
                'message' => "Statut du paiement producteur indisponible.",
                'meta' => [
                    'interoperabilite' => $interoperabilite,
                ],
            ], 200);
        }

        return response()->json([
            'success' => true,
            'data' => [
                // L'interrupteur maître : le paiement producteur est ouvert.
                'payment_open' => $snapshot['payment_open'],
                // « available » vaut DÉJÀ « paiement ouvert ET opérateur actif » :
                // le mobile n'a aucun ET à recalculer, donc aucune occasion de se tromper.
                'operators' => $snapshot['operators'],
            ],
            'message' => 'Statut du paiement producteur.',
            'meta' => [
                // À conserver côté mobile : tant qu'elle ne change pas, la copie
                // locale est à jour. Elle intègre l'accès de la coopérative :
                // fermer une coopérative doit changer la version, sinon le
                // mobile garderait sa copie où le Mobile Money est encore permis.
                'version' => md5($status->version() . ':' . $interoperabilite['parcours']),
                'interoperabilite' => $interoperabilite,
                'generated_at' => optional($status->generated_at)->toIso8601String(),
            ],
        ], 200);
    }

    /**
     * Relit l'état chez Push et l'applique. N'échoue jamais : en cas de panne on
     * sert la copie locale, même périmée, plutôt que rien.
     */
    private function reconcile(PanelysPushClient $pushClient): void
    {
        try {
            $response = $pushClient->producerPayoutStatus();

            if (!empty($response['success']) && !empty($response['object'])) {
                ProducerPayoutStatus::applySnapshot($response['object'], ProducerPayoutStatus::SOURCE_PULL);
                return;
            }

            Log::warning('producer payout : relecture chez Push sans résultat exploitable', [
                'http_status' => $response['http_status'] ?? null,
                'message' => $response['message'] ?? null,
            ]);
        } catch (\Throwable $e) {
            Log::error('producer payout : relecture chez Push impossible : '.$e->getMessage());
        }
    }
}
