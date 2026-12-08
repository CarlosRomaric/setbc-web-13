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
use App\Services\Push\PushPaymentSwitch;
use App\Services\Push\DepositOutcomeResolver;
use Illuminate\Support\Facades\Cache;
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
        // Un paiement « en vérification » n'est PAS un échec : Push n'a pas encore
        // dit si le dépôt est passé. Il ne descend pas au mobile tant que la
        // réconciliation n'a pas tranché ; le mobile ne reçoit que du relançable.
        $query = PaiementFailed::with('purchase.purchaseItems', 'purchase.user', 'purchase.year.speculation', 'purchase.farmer')->where('user_id', '=', auth()->user()->id)
            ->isUnPaid()
            ->relancable();

        /**
         * ⚠️ ON NE MONTRE QUE LES 2 DERNIERS PAIEMENTS EN ATTENTE.
         *
         * Le mobile bloque le bouton « Achat » au-delà de 5 paiements en
         * attente : quand Push échoue en série (coupure décidée au portail
         * développeur ou panne de Push), le délégué ne pourrait plus
         * travailler. On ne renvoie donc que les 2 plus récents, que les
         * paiements soient coupés ou non ; les autres restent en base
         * (IMPAYE) et visibles au back-office.
         */
        $data = $query->orderByDesc('created_at')
            ->limit(PushPaymentSwitch::PENDING_VISIBLE)
            ->get()
            ->sortBy('created_at')
            ->values();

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
        /**
         * ====================================================================
         *  UNE SEULE RELANCE À LA FOIS POUR CE PAIEMENT
         * ====================================================================
         *
         * ⚠️ CE VERROU EMPÊCHE UN DOUBLE DÉBIT, PAS UN DOUBLE CLIC.
         *
         * Le corps de la relance fait « je vérifie, puis j'agis » : il lit la
         * ligne paiement_failed, envoie l'argent, PUIS supprime la ligne. Tant
         * que la suppression n'a pas eu lieu — c'est-à-dire pendant tout
         * l'aller-retour avec Panelys — une seconde requête relit la même ligne,
         * la croit encore à payer, et repart chez Panelys avec une référence
         * neuve. Panelys voit alors deux opérations distinctes et débite deux
         * fois. Constaté en QA le 03/09/2026 : 21 appels, 3 débits réels.
         *
         * La clé porte l'identifiant du paiement, et non l'utilisateur : deux
         * relances de DEUX paiements différents doivent pouvoir avancer en
         * parallèle. Le délai de 120 s couvre l'appel Panelys le plus lent ;
         * il n'est là que comme filet si le processus meurt avant le finally.
         */
        $verrou = Cache::lock('payment-retry:'.$request->get('id'), 120);

        if (! $verrou->get()) {
            return response()->json([
                'success' => false,
                'message' => 'Une relance de ce paiement est deja en cours.',
            ], 409);
        }

        try {
            return $this->executerRelance($request);
        } finally {
            // Relâché même si Panelys échoue ou lève : sans cela, un échec
            // rendrait le paiement irrelançable pendant deux minutes.
            $verrou->release();
        }
    }

    /**
     * Le corps de la relance, exécuté sous verrou par retry().
     *
     * @param Request $request
     * @return JsonResponse
     */
    private function executerRelance(Request $request)
    {
        $errorReason = null;
        $data = null;

        // Retrieve the failed payment record
        $paiementFailed = PaiementFailed::where('id', '=', $request->get('id'))->first();

        /**
         * ⚠️ L'ABSENCE DE LA LIGNE N'EST PAS UNE ERREUR TECHNIQUE.
         *
         * Elle disparaît dès qu'une relance aboutit : ne plus la trouver
         * signifie donc que le paiement est DÉJÀ passé. Sans ce contrôle, on
         * lisait une propriété sur null — HTTP 500 — et le mobile, qui traite
         * un 500 comme une panne passagère, recommençait. C'est ce qui a produit
         * 18 des 21 appels de l'incident QA du 03/09/2026.
         */
        if (is_null($paiementFailed)) {
            return response()->json([
                'success' => false,
                'message' => 'Ce paiement a deja ete regle ou n\'existe plus.',
            ], 409);
        }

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

        /**
         * ⚠️ UN ACHAT DÉJÀ PAYÉ NE SE REJOUE PAS.
         *
         * Second garde-fou, indépendant de la ligne paiement_failed : si celle-ci
         * survit à un paiement abouti (réponse Panelys perdue, suppression
         * échouée), c'est le statut de l'achat qui empêche le second débit.
         */
        if ($purchase && $purchase->status === 'PAYE') {
            return response()->json([
                'success' => false,
                'message' => 'Cet achat est deja paye.',
            ], 409);
        }

        $estMobileMoney = $purchase && $purchase->gateway === Purchase::GATEWAY_MOBILE_MONEY;

        // ------------------------------------------------------------------
        //  UNE LIGNE « EN VÉRIFICATION » SE RELIT AVANT DE SE REJOUER
        // ------------------------------------------------------------------
        //
        // Le premier envoi n'a pas eu de réponse : l'argent est peut-être déjà
        // parti. On demande d'abord à Push ce qu'il en est. Payé → on termine
        // l'achat sans rien renvoyer ; refusé ou inconnu de Push → la relance
        // reprend son cours ; toujours indécis → refus, pour ne pas payer deux fois.
        $depotDejaConfirme = null;

        if ($paiementFailed->pending_verification) {
            $verification = app(DepositOutcomeResolver::class)->verifier($paiementFailed->reference);

            if ($verification->isPaid()) {
                $depotDejaConfirme = $verification;
            } elseif ($verification->isFailed() || $verification->isNotFound()) {
                $paiementFailed->leverVerification($verification->message);
                $paiementFailed->save();
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Paiement en cours de verification chez Panelys : relance impossible pour le moment. Le resultat sera mis a jour automatiquement.',
                    'pending_verification' => true,
                ], 409);
            }
        }

        /**
         * Paiements Push coupés depuis le portail développeur : la relance
         * échoue sans appeler Panelys. La ligne paiement_failed est laissée
         * telle quelle — le paiement reste « en attente » et pourra être
         * relancé une fois les paiements rétablis. 400 et non 503 : le mobile
         * traite un 5xx comme une panne passagère et recommence en boucle.
         */
        if (! $depotDejaConfirme && ($estMobileMoney || $amount > 0) && PushPaymentSwitch::isDisabled()) {
            return response()->json([
                'success' => false,
                'message' => PushPaymentSwitch::MESSAGE . ' Le paiement reste en attente : relancez-le une fois les paiements rétablis.',
            ], 400);
        }

        if ($depotDejaConfirme) {
            // Push avait bien crédité le producteur : on solde sans rien renvoyer.
            // Le montant déposé est celui figé sur l'achat (ou sur la ligne d'échec) :
            // la mise à jour de l'achat plus bas le relit pour un achat Mobile Money.
            $montantDepot = $estMobileMoney ? (int) ($purchase->deposit_amount ?: $paiementFailed->amount) : 0;
            $data = ['success' => true, 'data' => ['transactionId' => $depotDejaConfirme->transactionId ?: $reference]];
        } elseif ($estMobileMoney) {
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

            /**
             * ================================================================
             *  ⚠️ LE DÉLÉGUÉ PEUT CHANGER LA RÉPARTITION À LA RELANCE
             * ================================================================
             *
             * Constaté en QA sur un achat Mobile Money de 70 000 : 50 000 à verser
             * sur le téléphone, 20 000 en espèces DÉJÀ remis au producteur. Le
             * versement des 50 000 a échoué. À la relance, le délégué a choisi une
             * AUTRE répartition : 30 000 sur le téléphone, 20 000 de plus en
             * espèces. L'achat vaut alors 40 000 en espèces et 30 000 en Mobile
             * Money — toujours 70 000.
             *
             * Le serveur relisait le dépôt sur l'achat et ignorait ce choix : il
             * redemandait 50 000 à Panelys. Le producteur aurait touché 40 000 en
             * espèces PLUS 50 000 sur son téléphone, soit 90 000 pour un achat de
             * 70 000. Et le back-office continuait d'afficher l'ancienne
             * répartition, puisque rien n'était réécrit.
             *
             * ----------------------------------------------------------------
             *  ⚠️ LA NOUVELLE PART MOBILE MONEY ARRIVE DANS « amount_espece »
             * ----------------------------------------------------------------
             *
             * Le nom ment. Le payload relevé en QA porte
             *
             *     amount_push    : "0"
             *     amount_espece  : "30000.0"    la part MOBILE MONEY
             *     deposit_amount : 20000        la part ESPÈCES
             *
             * Les deux champs sont inversés par rapport à leur nom. On ne lit donc
             * QUE « amount_espece », et on ignore le « deposit_amount » de la
             * requête : dans ce relevé il vaut à la fois l'ancienne part espèces et
             * la nouvelle, il n'apprend rien et pourrait tromper.
             *
             * ⚠️ CE CHAMP N'A PAS LE MÊME SENS SELON LE CANAL. Sur une relance PUSH,
             * « amount_espece » porte une part espèces — et le serveur l'ignore, il
             * la déduit du total. Ici il porte une part Mobile Money. La lecture
             * reste donc enfermée dans cette branche, et n'en sort pas.
             *
             * ----------------------------------------------------------------
             *  ⚠️ ON NE DÉPOSE JAMAIS PLUS QUE CE QUI A ÉCHOUÉ
             * ----------------------------------------------------------------
             *
             * Une relance rejoue un paiement manqué, elle n'en crée pas un nouveau.
             * Le mobile ayant déjà envoyé des TOTAUX là où des PARTS sont attendues,
             * une part qui dépasse le montant en échec n'est pas une répartition :
             * c'est le défaut connu. On n'invente alors rien — on retombe sur le
             * dépôt d'origine, celui que l'achat avait promis.
             */
            $montantEnEchec = (int) $paiementFailed->amount;
            $partAnnoncee = (int) $request->get('amount_espece', 0);

            $repartitionRevue = $partAnnoncee > 0
                && $montantEnEchec > 0
                && $partAnnoncee <= $montantEnEchec;

            $montantDepot = $repartitionRevue
                ? $partAnnoncee
                : (int) ($purchase->deposit_amount ?: $paiementFailed->amount);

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

        // Sort inconnu à la relance : même règle qu'à l'achat, la ligne passe en
        // vérification et toute relance est refusée jusqu'à la réponse de Push.
        $relanceInconnue = DepositOutcomeResolver::estInconnu($data)
            || ($estMobileMoney && isset($payout) && $payout->state === \App\Models\FarmerPayout::STATE_SENT);

        if ($relanceInconnue) {
            $paiementFailed->marquerEnVerification();
            $paiementFailed->save();

            return response()->json([
                'success' => false,
                'message' => 'Panelys n\'a pas confirme le paiement : il est place en verification et sera mis a jour automatiquement. Ne le relancez pas pour le moment.',
                'pending_verification' => true,
            ], 409);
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

                /**
                 * La part réellement versée. Sur un achat Mobile Money c'est le
                 * dépôt QUI VIENT D'ÊTRE FAIT — pas celui d'origine : le délégué a
                 * pu revoir la répartition au moment de relancer.
                 */
                $partVersee = $estMobileMoney ? (int) $montantDepot : (int) $amount;

                /**
                 * Si le total est inconnu — un achat sans pesée, ce qui ne devrait
                 * pas exister — on ne peut rien déduire : on garde ce qu'on a reçu
                 * plutôt que d'écrire un zéro qui effacerait la part espèces.
                 *
                 * ⚠️ SAUF SUR UN ACHAT MOBILE MONEY, où « amount_espece » ne porte
                 * PAS une part espèces mais la part Mobile Money (voir la branche
                 * de relance plus haut). L'y recopier inscrirait 30 000 d'espèces
                 * pour un versement de 30 000 sur le téléphone — le montant compté
                 * deux fois. Faute de total, on ne touche donc à rien.
                 */
                $partEspeces = $totalDeLAchat > 0
                    ? max($totalDeLAchat - $partVersee, 0)
                    : ($estMobileMoney ? (int) $purchase->cash_amount : (int) $cash);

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
                } else {
                    /**
                     * ⚠️ LA RÉPARTITION RÉELLE, PAS CELLE QUI AVAIT ÉTÉ PROMISE.
                     *
                     * Sans cette ligne, l'achat gardait le dépôt d'origine : le
                     * back-office affichait 50 000 sur le téléphone et 20 000 en
                     * espèces alors que 30 000 étaient partis et 40 000 remis de
                     * la main à la main. Un écran parfaitement lisible, et faux —
                     * et c'est cet écran qui sert aux rapprochements.
                     */
                    $misesAJour['deposit_amount'] = $partVersee;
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

                $addresses = [$purchase->farmer->phone];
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
