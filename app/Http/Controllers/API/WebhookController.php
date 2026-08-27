<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Agribusiness;
use App\Models\User;
use App\Models\Rechargement;
use App\Models\ProducerPayoutStatus;
use Carbon\Carbon;

class WebhookController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }


    public function index(Request $request)
    {
        switch ($request->eventId) {
            case 'coop.lock':
                return $this->coopLock($request);
                break;
            case 'coop.unlock':
                return $this->coopUnlock($request);
                break;
            case 'delg.lock':
                return $this->delegueLock($request);
                break;
            case 'delg.unlock':
                return $this->delegueUnlock($request);
                break;
            case 'coop.bank_deposit_validated':
                return $this->updateBankDepositStatus($request);
                break;
            case 'producer_payout.availability_changed':
                return $this->producerPayoutAvailabilityChanged($request);
                break;
            default:
                return $this->eventNotFound();
                break;
        }
    }

    public function eventNotFound()
    {
        return response()->json([
            'status' => false,
            'message' => 'Event Id not found.'
        ]);
    }

    public function coopLock(Request $request)
    {
        $pos_id = $request['object']['contact'];
        $agribusienss = Agribusiness::where('phone', $pos_id)->get()->first();
        if (!is_null($agribusienss)) {
            $users = $agribusienss->users;
            foreach ($users as $user) {
                $user->disable();
            }

            $message = count($users) . ' users were disabled';
            return response()->json([
                'status' => true,
                'message' => $message
            ]);

        } else {
            return response()->json([
                'status' => false,
                'message' => 'Agribusiness not foud'
            ]);
        }
    }

    public function coopUnlock(Request $request)
    {
        $pos_id = $request['object']['contact'];
        $agribusienss = Agribusiness::where('phone', $pos_id)->get()->first();
        if (!is_null($agribusienss)) {
            $users = $agribusienss->users;
            foreach ($users as $user) {
                $user->enable();
            }

            $message = count($users) . ' users were enabled';
            return response()->json([
                'status' => true,
                'message' => $message
            ]);

        } else {
            return response()->json([
                'status' => false,
                'message' => 'Agribusiness not foud'
            ]);
        }
    }

    public function delegueLock(Request $request)
    {
        $username = $request['object']['username'];
        $user = User::where('username_panelys', $username)->get()->first();
        if (!is_null($user)) {
            $user->disable();
            return response()->json([
                'status' => true,
                'message' => 'User was locked'
            ]);

        } else {
            return response()->json([
                'status' => false,
                'message' => 'User not found'
            ]);
        }
    }

    public function delegueUnlock(Request $request)
    {
        $username = $request['object']['username'];
        $user = User::where('username_panelys', $username)->get()->first();
        if (!is_null($user)) {
            $user->enable();
            return response()->json([
                'status' => true,
                'message' => 'User was unlocked'
            ]);

        } else {
            return response()->json([
                'status' => false,
                'message' => 'User not found'
            ]);
        }
    }

    /**
     * ------------------------------------------------------------------------
     *  LE PAIEMENT PRODUCTEUR VIENT DE S'OUVRIR, DE SE FERMER, OU UN OPÉRATEUR
     *  MOBILE MONEY VIENT DE CHANGER DE DISPONIBILITÉ
     * ------------------------------------------------------------------------
     *
     * Un gestionnaire Panelys a basculé un interrupteur de l'écran Push
     * « Paramétrages > Gestion des services > Transfert Producteur ».
     *
     * La charge utile est un INSTANTANÉ COMPLET (le service ET tous ses
     * opérateurs), jamais un delta : la livraison webhook de Push part en
     * « fire-and-forget » et sa file n'est pas ordonnée, donc un message peut se
     * perdre ou arriver en retard. Un instantané perdu se répare tout seul au
     * suivant ; un delta perdu nous laisserait durablement dans l'erreur.
     *
     * ⚠️ L'état est lu dans le CORPS (`object.paymentOpen`), jamais déduit de
     * l'eventId : l'identifiant d'événement est un aiguillage, le corps est la
     * vérité. Côté Push, les événements coop.lock/coop.unlock souffrent
     * précisément d'avoir confondu les deux.
     *
     * On répond toujours 200, y compris en cas de rejet : un 4xx/5xx déclencherait
     * trois nouvelles tentatives de Push pour un message que nous avons
     * délibérément écarté.
     */
    public function producerPayoutAvailabilityChanged(Request $request)
    {
        $object = $request['object'];

        if (!is_array($object)) {
            return response()->json([
                'status' => false,
                'message' => 'Missing object payload.'
            ]);
        }

        $applied = ProducerPayoutStatus::applySnapshot($object, ProducerPayoutStatus::SOURCE_WEBHOOK);

        // Non appliqué = instantané plus ancien que celui déjà enregistré (arrivée
        // dans le désordre). Ce n'est pas une erreur : il n'y avait rien à faire.
        return response()->json([
            'status' => true,
            'applied' => $applied,
            'message' => $applied
                ? 'Producer payout availability updated'
                : 'Snapshot ignored (older than the stored one)'
        ]);
    }

    public function updateBankDepositStatus(Request $request)
    {
        $reference = $request['object']['reference'];
        $status = $request['object']['status'];
        $rechargement = Rechargement::where('reference', $reference)->get()->first();
        if (!is_null($rechargement)) {
            if ($status == 'TOP UP DONE') {
                $rechargement->status = 'TOP UP DONE';
                $rechargement->updated_at = Carbon::now()->format('Ymd H:i');
                $rechargement->save();
            } else {
                $rechargement->status = 'TOP UP FAILED';
                $rechargement->updated_at = Carbon::now()->format('Ymd H:i');
                $rechargement->save();
            }
            return response()->json([
                'status' => true,
                'message' => 'Chargement status updated'
            ]);
        } else {
            return response()->json([
                'status' => false,
                'message' => 'Chargement not found'
            ]);
        }
    }

}
