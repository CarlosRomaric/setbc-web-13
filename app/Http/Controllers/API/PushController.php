<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\RechargeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Mail\RechargeRequestMail;
use Illuminate\Support\Facades\Mail;
use Panelys\Push\Facades\Push as PanelysPush;
use App\Mail\HeureTpeNonSynchroniseeMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;
use Throwable;


class PushController extends Controller
{

    /** 
     * 
     * PushController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function balance(Request $request)
    {
        $this->alerterSiHeureDecalee($request);

        $data = PanelysPush::balanceByUsername($request->user()->username_panelys);

        if ($data['success']) {
            return response()->json([
                'success' => true,
                'message' => 'Balance information has returned successfully.',
                'data' => $data['data']
            ], 200);
        }

        return response()->json([
            'success' => false,
            'message' => 'Balance information retrieving error.'
        ], 400);
    }

    /**
     * Écart maximal toléré entre l'horloge du TPE et celle du serveur, en
     * secondes (25 minutes). Au-delà, l'équipe Push est prévenue.
     */
    private const ECART_HEURE_TOLERE = 1500;

    /**
     * ========================================================================
     *  PRÉVENIR L'ÉQUIPE PUSH QU'UN TPE A UNE HORLOGE DÉRÉGLÉE
     * ========================================================================
     *
     * Le TPE envoie son heure dans l'en-tête « device-time » à chaque demande
     * de solde. Si elle s'écarte de plus de 25 minutes de celle du serveur,
     * l'équipe Push reçoit une alerte.
     *
     * ⚠️ INCIDENT PROD (novembre 2026) — TROIS RÈGLES, ET POURQUOI
     *
     * L'alerte partait à CHAQUE demande de solde, sans limite : environ 95 %
     * des mails de SNT (~900 par heure). Le service d'envoi d'Amazon (SES)
     * saturait et refusait les autres mails, dont les extractions Excel.
     *
     * 1. UNE SEULE ALERTE PAR UTILISATEUR ET PAR JOUR. La demande de solde ne
     *    transmet pas le numéro de série du TPE : l'utilisateur connecté (le
     *    délégué) est ce qui identifie l'appareil. Cache::add() n'écrit que si
     *    la clé n'existe pas encore, de façon atomique : deux demandes
     *    simultanées ne peuvent pas envoyer deux alertes.
     * 2. L'ALERTE PART EN FILE D'ATTENTE (Mail::queue), jamais pendant la
     *    requête du TPE.
     * 3. RIEN DE TOUT CELA NE PEUT FAIRE ÉCHOUER LE SOLDE. Une heure illisible,
     *    une file indisponible : on le note dans le journal et on répond au TPE.
     *    L'alerte est secondaire, le solde est essentiel.
     */
    private function alerterSiHeureDecalee(Request $request): void
    {
        if (! $request->hasHeader('device-time')) {
            return;
        }

        try {
            // now() plutôt que new DateTime() : même heure en production, mais
            // les tests peuvent la figer (Carbon::setTestNow).
            $heureDuTpe = Carbon::parse($request->header('device-time'));
            $heureDuServeur = now();

            $ecart = abs($heureDuServeur->getTimestamp() - $heureDuTpe->getTimestamp());

            if ($ecart <= self::ECART_HEURE_TOLERE) {
                return;
            }

            $user = $request->user();
            $cle = 'alerte-heure-tpe:' . $user->id . ':' . now()->format('Y-m-d');

            // Vrai seulement la PREMIÈRE fois de la journée pour cet utilisateur.
            if (! Cache::add($cle, true, now()->endOfDay())) {
                return;
            }

            Mail::to(config('setbc.notifications.tpe_heure_non_synchronisee'))
                ->queue(new HeureTpeNonSynchroniseeMail($user, $heureDuTpe, $heureDuServeur));
        } catch (Throwable $e) {
            // Pas de numéro ni de téléphone dans le journal : l'identifiant suffit
            // pour retrouver le compte.
            Log::warning('Alerte « heure du TPE » non envoyée', [
                'user_id' => optional($request->user())->id,
                'erreur' => $e->getMessage(),
            ]);
        }
    }

    public function transfer(Request $request)
    {
        $amount = $request->get('amount');
        $posId = $request->get('pos_id');
        $senderNumber = $request->get('sender_number');
        $receiverNumber = $request->get('receiver_number');

        $data = PanelysPush::transfer($amount, $posId, $senderNumber, $receiverNumber);

        if ($data['success']) {
            return response()->json([
                'success' => true,
                'message' => 'The transfer of UV to the farmer has been successfully completed.',
                'data' => $data['data']
            ], 200);
        }

        return response()->json([
            'success' => false,
            'message' => 'The transfer of UV to the farmer failed.'
        ], 400);
    }

}
