<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Jobs\SendSmsJob;
use App\Models\Farmer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\PaiementFailed;
use App\Models\Purchase;
use App\Models\PurchaseSms;
use Carbon\Carbon;
use Exception;
use Panelys\Push\Facades\Push as PanelysPush;
use Illuminate\Support\Facades\Log;


class PaiementController extends Controller
{

    /**
     * PaiementController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function failed(Request $request)
    {
        $data = PaiementFailed::with('purchase.purchaseItems', 'purchase.user', 'purchase.year.speculation', 'purchase.farmer')->where('user_id', '=', auth()->user()->id)
            ->isUnPaid()
            ->orderBy('created_at')
            ->get();

        foreach ($data as $record) {
            // Loop through each purchase item and assign the amount_push value to the amount key
            if (isset($record->purchase) && isset($record->purchase->purchaseItems)) {
                if (is_null($record->purchase->cash_amount)) {
                    $record->purchase->cash_amount = "0";
                }

                if (is_null(($record->purchase->setbc_reference))) {
                    $record->purchase->setbc_reference = $record->purchase->reference;
                }

                /**
                 * ⚠️ LE MONTANT AFFICHÉ EN FACE DE LA PESÉE.
                 *
                 * Cette ligne recopiait « amount_push » sans condition. Or sur un
                 * achat MOBILE MONEY ce champ vaut ZÉRO — rien ne transite par le
                 * compte push, tout passe par le dépôt. Le délégué lisait donc
                 * « 0 F » en face d'un achat de 14 000, sur l'écran même où il
                 * décide de relancer le paiement. Un chiffre parfaitement lisible,
                 * et faux.
                 *
                 * Le montant retenu suit désormais le canal de l'achat, comme le
                 * fait la relance elle-même.
                 */
                $montantDuCanal = $record->purchase->gateway === Purchase::GATEWAY_MOBILE_MONEY
                    ? $record->purchase->deposit_amount
                    : $record->purchase->amount_push;

                foreach ($record->purchase->purchaseItems as $item) {
                    $item->amount = $montantDuCanal;
                }
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Failed paiement list has returned successfully.',
            'data' => $data
        ], 200);
    }

    public function retry(Request $request)
    {
        $errorReason = null;
        $data = null;

        // Retrieve the failed payment record
        $paiementFailed = PaiementFailed::where('id', '=', $request->get('id'))->first();
        $reference = $paiementFailed->reference;
        // Extract amount and POS details from request and failed payment record
        $amount = $request->get('amount_push', $paiementFailed->amount);
        $posId = $paiementFailed->pos_id;
        $senderNumber = $paiementFailed->sender;
        $cash = $request->get('amount_espece', 0);

        // L'achat concerné, retrouvé AVANT de choisir le canal : c'est lui qui
        // dit comment le paiement doit être rejoué.
        $purchase = Purchase::with('farmer', 'purchaseItems')
            ->where($paiementFailed->type == 'OFFLINE' ? 'reference_synchro' : 'reference', '=', $paiementFailed->reference)
            ->first();

        $estMobileMoney = $purchase && $purchase->gateway === Purchase::GATEWAY_MOBILE_MONEY;

        if ($estMobileMoney) {
            /**
             * ================================================================
             *  RELANCE D'UN ACHAT MOBILE MONEY : ON REJOUE LE MÊME PAIEMENT
             * ================================================================
             *
             * ⚠️ AVANT, LA RELANCE CHANGEAIT DE CANAL SANS LE DIRE. Elle
             * appelait transferByMatricule(), c'est-à-dire un transfert PUSH qui
             * crédite la CARTE du producteur. Or l'achat avait promis un
             * versement sur son TÉLÉPHONE. Le producteur attendait de l'argent
             * sur son Mobile Money et le retrouvait — au mieux — ailleurs, sans
             * que rien à l'écran ne signale la substitution.
             *
             * Tout ce qu'il faut est figé sur l'achat au moment de la vente :
             * le montant du dépôt et le numéro Mobile Money CONFIRMÉ. On ne
             * relit donc pas le numéro actif de la fiche — il a pu changer
             * depuis, et payer sur un autre numéro que celui annoncé au
             * producteur serait pire que ne pas payer.
             */
            $farmer = $purchase->farmer;
            $montantDepot = (int) ($purchase->deposit_amount ?: $paiementFailed->amount);

            $payout = app(\App\Services\MobileMoney\FarmerPayoutLauncher::class)->envoyer([
                'farmer_id' => $farmer->id,
                'matricule' => $farmer->identifier,
                'delegue_id' => $purchase->user_id,
                'sender_number' => \App\Models\FarmerPayout::normalizeSenderNumber($senderNumber),
                'pos_id' => (int) $posId,
                'deposit_amount' => $montantDepot,
                'payout_amount' => $montantDepot,
                'receiver_prefix' => '225',
                'receiver_reference' => $purchase->mobile_money_phone,
                'gateway' => \App\Models\FarmerPayout::GATEWAY_MOBILE_MONEY,
                'transaction_reason' => "Achat {$paiementFailed->reference}",
            ]);

            if (\App\Services\MobileMoney\FarmerPayoutLauncher::depotAbouti($payout)) {
                $data = ['success' => true, 'data' => ['transactionId' => $payout->deposit_reference ?: $reference]];
            } else {
                $data = [
                    'success' => false,
                    'data' => ['msg' => $payout->panelys_message ?: 'Depot Mobile Money refuse.'],
                ];
            }

            Log::info('Relance Mobile Money -> farmer payout #'.$payout->id.' state '.$payout->state);
        } elseif ($amount > 0) {

            try {
                // Retrieve the farmer's identifier using the receiver's phone number
                $farmer = Farmer::where('phone', '=', $paiementFailed->receiver)->first();
                $data = PanelysPush::transferByMatricule($amount, $posId, $senderNumber, $farmer->identifier, $paiementFailed->reference);

            } catch (Exception $e) {
                $errorReason = $e->getMessage();
            }

        } else {
            $data = ['success' => true, 'data' => ['transactionId' => $reference]];

        }

        if (is_array($data) && $data['success']) {
            $reference = $data['data']['transactionId'];

            if ($purchase) {
                /**
                 * ================================================================
                 *  ⚠️ LA PART ESPÈCES EST CE QUI RESTE, PAS CE QUE LE MOBILE DIT
                 * ================================================================
                 *
                 * Constaté en QA sur un achat PUSH mixte de 4 000 F : 2 000 sur la
                 * carte, 2 000 en espèces. Le mobile a relancé avec
                 *
                 *     amount_push   : 2000     la part carte, correcte
                 *     amount_espece : 4000     le TOTAL, et non la part espèces
                 *
                 * Le transfert lui-même était juste — 2 000 sont bien partis sur la
                 * carte — mais l'achat se retrouvait avec 2 000 + 4 000 = 6 000
                 * réglés pour un achat de 4 000.
                 *
                 * Aucun franc n'est créé, les espèces passent de la main à la main.
                 * Mais la comptabilité de l'achat devient fausse, et elle alimente
                 * l'historique, les exports et les rapprochements. C'est le même
                 * défaut que sur l'achat Mobile Money mixte : le mobile met le TOTAL
                 * dans un champ qui attend une PART.
                 *
                 * On déduit donc la part espèces au lieu de la recopier : c'est ce
                 * qui reste du total une fois retirée la part réellement versée. Le
                 * total vient de l'achat, pas de la requête.
                 */
                $totalDeLAchat = (int) ($purchase->total_amount_purchase
                    ?: $purchase->purchaseItems->sum('amount'));

                $partVersee = $estMobileMoney ? (int) $purchase->deposit_amount : (int) $amount;

                // Si le total est inconnu — un achat sans pesée, ce qui ne devrait
                // pas exister — on ne peut rien déduire : on garde ce qu'on a reçu
                // plutôt que d'écrire un zéro qui effacerait la part espèces.
                $partEspeces = $totalDeLAchat > 0
                    ? max($totalDeLAchat - $partVersee, 0)
                    : (int) $cash;

                $misesAJour = [
                    'reference' => $reference,
                    'status' => 'PAYE',
                    'cash_amount' => $partEspeces,
                    /**
                     * ⚠️ UN OBJET CARBON, PAS UNE CHAÎNE PRÉ-FORMATÉE.
                     *
                     * « Ymd H:0:0 » produit « 20260831 10:0:0 », que SQL Server
                     * accepte et que MySQL REJETTE (« Incorrect datetime value »).
                     * La relance partait donc en erreur 500 sur toute machine de
                     * développement. Même correction que dans PurchaseController.
                     * startOfHour() préserve le comportement exact : minutes et
                     * secondes à zéro.
                     */
                    'date_paiement' => Carbon::now()->startOfHour(),
                ];

                /**
                 * ⚠️ « amount_push » RESTE NUL SUR UN ACHAT MOBILE MONEY.
                 *
                 * Rien ne transite par le compte push : tout passe par le dépôt.
                 * L'écraser avec le montant relancé ferait apparaître l'achat
                 * comme un paiement par carte dans l'historique et dans les
                 * exports — deux canaux confondus, sans que personne ne puisse
                 * plus distinguer l'un de l'autre après coup.
                 */
                if (! $estMobileMoney) {
                    $misesAJour['amount_push'] = $amount;
                }

                $purchase->update($misesAJour);

                // Update the associated PurchaseSms record if the payment type is OFFLINE
                if ($paiementFailed->type == 'OFFLINE') {
                    PurchaseSms::where('reference', '=', $purchase->reference_synchro)->update([
                        'reference_panelys' => $reference,
                        'status' => 'PAYE'
                    ]);
                }
            }

            // Update the failed payment record status and delete it
            $paiementFailed->update(['status' => 'PAYE']);
            $paiementFailed->delete();

            // Send a confirmation SMS to the farmer
            try {
                $date = Carbon::now()->format('d/m/Y H:i');
                $quantity = $purchase->purchaseItems->sum('weight');
                $totalAmount = $purchase->purchaseItems->sum('amount');

                $addresses = [$purchase->farmer->phone, '0709851750', '0502227585'];
                $content = "Recu d'achat {$purchase->year->speculation->speculation_name}\n Quantite net: $quantity Kg\n Montant net paye: $totalAmount XOF\n Ref: $reference\n Date: $date\n Agent: {$purchase->user->lastname} {$purchase->user->firstname}";

                SendSmsJob::dispatch($addresses, $content);

            } catch (Exception $e) {
                Log::error($e->getMessage());
            }

            return response()->json([
                'success' => true,
                'message' => 'The transfer of UV to the farmer has been successfully completed.',
                'data' => $data['data']
            ], 200);
        }

        // Update the failed payment record with the error reason
        $paiementFailed->update(['reason' => is_array($data) && isset($data['data']['msg']) ? $data['data']['msg'] : $errorReason]);

        return response()->json([
            'success' => false,
            'message' => is_array($data) && isset($data['data']['msg']) ? $data['data']['msg'] : $errorReason,
            'data' => $data ?? $errorReason,
        ], 400);
    }

}
