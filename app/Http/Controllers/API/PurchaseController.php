<?php

namespace App\Http\Controllers\API;

use App\Services\Sealed\SealedFormatPolicy;
use DB;
use Exception;
use Carbon\Carbon;
use App\Models\Year;
use App\Models\Farmer;
use App\Services\Farmer\PurchaseFarmerResolver;
use App\Services\Farmer\PreEnregistrementsEnAttente;
use App\Models\FarmerMobileMoneyNumber;
use App\Models\Sealed;
use App\Jobs\SendSmsJob;
use App\Models\Purchase;
use App\Models\Chargement;
use App\Models\PurchaseSms;
use App\Models\Speculation;
use App\Models\PurchaseItem;
use Illuminate\Http\Request;
use Panelys\Sms\Facades\Sms;
use App\Models\ChargementItem;
use App\Models\PaiementFailed;
use App\Models\VerifiedPurchase;
use Illuminate\Http\JsonResponse;
use App\Services\Sealed\SealedUsage;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use App\Models\VerifiedPurchaseItem;
use Illuminate\Support\Facades\Redis;
use App\Jobs\ProcessPurchaseVerification;
use Illuminate\Database\Eloquent\Builder;
use Panelys\Push\Facades\Push as PanelysPush;
use App\Services\Push\DepositOutcomeResolver;
use App\Services\Push\PushPaymentSwitch;
use App\Http\Requests\API\PurchaseVerificationRequest;
use Illuminate\Support\Facades\Mail;
use App\Mail\DuplicateSealedMail;
use App\Support\DateTerminal;
use App\Support\Interblocage;
use App\Support\InteroperabiliteAccess;

class PurchaseController extends Controller
{
    /** Poids cumulé maximum (kg) des lignes d'achat d'un même scellé, demi-sacs compris. */
    public const POIDS_MAX_PAR_SCELLE = 91;

    /**
     *
     * PurchaseController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function index(Request $request)
    {
        $data = Purchase::query()
            ->with('farmer', 'purchaseItems', 'user', 'year.speculation', 'depotventes')
            ->where('user_id', $request->user()->id)
            ->filter($request->only('search'))
            ->fromYear($request->only('year_id'))
            ->orderByDesc('created_at')
            ->take(50)
            ->get();

        return response()->json($data, 200);
    }

    /**
     * ⚠️ « P-ddd-ddd » N'OFFRAIT QUE 810 000 RÉFÉRENCES — ÉPUISÉES LE 02/11/2026.
     *
     * 807 796 étaient prises : generateRef() tirait des centaines de fois avant de
     * tomber sur une libre (une requête SQL par tirage), l'achat dépassait le délai,
     * et la clé hash: posée par PreventSameRequestSync renvoyait 429 à chaque
     * nouvel essai du terminal (« Échec de paiement »). Le second bloc passe à
     * 4 chiffres : 8,1 millions de références, les anciennes restent valables.
     */
    private function code()
    {
        $firstPrefix = random_int(100, 999);
        $secondPrefix = random_int(1000, 9999);

        return "P-{$firstPrefix}-{$secondPrefix}";
    }

    /**
     * Deux numéros Mobile Money désignent-ils la même ligne ?
     *
     * On compare les 10 DERNIERS chiffres de chacun, une fois tout ce qui n'est
     * pas un chiffre retiré. Ainsi « 0576919999 » (fiche), « 0576919999 »
     * (receiver_reference) et même un « +225 0576919999 » ou un préfixe séparé se
     * ramènent au même « 576919999 » et se reconnaissent, sans qu'on ait à deviner
     * le format exact que le mobile enverra.
     *
     * Deux valeurs vides ne « correspondent » jamais : une comparaison de vide à
     * vide laisserait passer un achat Mobile Money sans destination réelle.
     */
    private function sameMobileMoneyNumber(?string $a, ?string $b): bool
    {
        $lastTenDigits = static function (?string $number): string {
            return substr(preg_replace('/\D/', '', (string) $number), -10);
        };

        $normalizedA = $lastTenDigits($a);

        return $normalizedA !== '' && $normalizedA === $lastTenDigits($b);
    }

    /**
     * Complète le numéro Mobile Money actif avec les infos de routage transmises à
     * l'achat (préfixe pays, point de vente).
     *
     * Ces deux valeurs n'existent pas au moment de la confirmation OTP (le parcours
     * OTP ne les transporte pas) : c'est l'achat qui nous les apporte. On les
     * conserve sur le numéro pour qu'il porte tout ce qu'il faut au versement
     * Mobile Money à venir.
     *
     * On n'écrit que si quelque chose change : réécrire à l'identique salirait
     * updated_at à chaque achat sans aucune raison.
     */
    private function fillMobileMoneyRoutingInfo(FarmerMobileMoneyNumber $number, Request $request): void
    {
        $prefix = $request->get('receiver_prefix');
        $posId = $request->get('pos_id');
        $changed = false;

        if (! empty($prefix) && $number->receiver_prefix !== $prefix) {
            $number->receiver_prefix = $prefix;
            $changed = true;
        }

        if (! empty($posId) && $number->pos_id !== $posId) {
            $number->pos_id = $posId;
            $changed = true;
        }

        if ($changed) {
            $number->save();
        }
    }

    private function generateRef()
    {
        $code = $this->code();

        // Load the JSON data (assuming you have a method to load it)
        $jsonPath = storage_path('app/references.json'); // Define the correct path to your JSON file
        $refpartnerCodes = json_decode(file_get_contents($jsonPath), true);

        // Check if the code exists in the JSON file
        if (in_array($code, $refpartnerCodes)) {
            return $this->generateRef(); // Recursive call if the code exists in the JSON file
        }

        if (
            Purchase::query()->where('reference', '=', $code)
                ->orWhere('setbc_reference', '=', $code)
                ->exists()
        ) {
            return $this->generateRef(); // Recursive call if the code exists
        }

        return $code;
    }

    private function generatePurchaseReceiptRef()
    {
        $firstPrefix = random_int(100, 999);
        $secondPrefix = random_int(100, 999);

        return "REP-{$firstPrefix}-{$secondPrefix}";
    }

    private function purchaseReceiptReference()
    {
        $reference = $this->generatePurchaseReceiptRef();
        if (VerifiedPurchase::query()->where('reference', '=', $reference)->exists()) {
            $this->purchaseReceiptReference();
        }
        return $reference;
    }

    public function update(Request $request)
    {

        $purchase = Purchase::where('reference', $request->get('id'))->first();
        $paiement_failed = PaiementFailed::where('reference', $id)->first();

        if (!$purchase) {
            return response()->json([
                'code' => 404,
                'message' => 'Purchase not found'
            ], 404);
        }

        if (!$paiement_failed) {
            return response()->json([
                'code' => 404,
                'message' => 'PaiementFailed not found'
            ], 404);
        }

        if ($purchase->status === 'PAYE') {
            return response()->json([
                'code' => 400,
                'message' => 'Purchase is already marked as PAYE'
            ], 400);
        }

        // Update purchase status
        $purchase->status = 'PAYE';
        $purchase->reference = $request->input('reference', $id);
        $purchase->save();

        // Delete PaiementFailed record
        $paiement_failed->delete();

        return response()->json([
            'code' => 200,
            'message' => 'Purchase updated successfully'
        ]);
    }


    /**
     * @param Request $request
     * @return JsonResponse
     * @throws Exception
     */
    public function store(Request $request)
    {
        app(SealedFormatPolicy::class)->assertItems($request->get('weights'), $request->user()->agribusiness);

        $errorReason = null;
        $result = null;

        $reference = $this->generateRef();

        $user = $request->user();
        $speculation = Speculation::where('speculation_name', $request->get('speculation_name'))->first(); //send specualation_name instead of year_id from mobile
        if (is_null($speculation)) {
            $speculation = Speculation::where('speculation_name', 'Cacao')->get()->first();
        }
        $year = Year::where('speculation_id', $speculation->id)->where('state', '1')->first();
        $farmer = Farmer::where('phone', '=', $request->get('phone'))->orWhere('id', $request->get('farmer_id'))->first();

        // Producteur refusé à la synchro pour la limite de pré-enregistrement :
        // la limite bloque sa création, pas son achat. On le crée maintenant.
        if (is_null($farmer)) {
            $farmer = app(PreEnregistrementsEnAttente::class)->creerPourAchat($request->get('farmer_id'), $user);
        }

        // Fiche pré-enregistrée doublée d'une fiche carte (même téléphone) :
        // l'achat va à la fiche carte.
        $farmer = PurchaseFarmerResolver::resolve($farmer);

        if (is_null($farmer)) {
            return response()->json([
                'success' => false,
                'message' => 'Ce producteur n\'existe pas.',
                'meta' => []
            ], 400);
        }

        //$farmer = Farmer::where('id', '=', $request->get('farmer_id'))->first();


        // Un en-tête SANS sacs n'est pas un achat effectué : c'est une requête morte
        // en route (voir PreventSameRequestSync::isAbandonedPurchase). On le laisse
        // compléter : firstOrCreate plus bas reprend cet en-tête et y ajoute les sacs.
        if (Purchase::where('reference_synchro', '=', $request->input('id'))->whereHas('purchaseItems')->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Le paiement de la pesée a bien été effectué.',
                'meta' => []
            ], 400);
        }

        $amountPush = (int) $request->get('amount_push');


        if (is_float($amountPush)) {
            return response()->json([
                'success' => false,
                'message' => 'Le format du montant est incorrect.',
                'meta' => []
            ], 400);
        }

        // --------------------------------------------------------------------
        //  PAR QUEL CANAL LE PRODUCTEUR EST-IL PAYÉ ?
        // --------------------------------------------------------------------
        //
        // Le mobile nous nomme le canal dans « gateway ». Une seule valeur est
        // nommée : « MOBILE MONEY ». Pour un achat direct (carte push), le mobile
        // n'envoie RIEN — gateway reste donc null, et c'est le sens attendu (voir
        // la migration). Inutile de valider une liste : tout ce qui n'est pas
        // « MOBILE MONEY » est un achat direct.
        $gateway = $request->get('gateway');
        $isMobileMoney = ($gateway === Purchase::GATEWAY_MOBILE_MONEY);

        // Coopérative absente de config/interoperabilite.php (cooperatives_ouvertes) :
        // refus AVANT tout en-tête d'achat et tout dépôt. Le mobile est censé
        // l'avoir su par producer-payout-status ; ceci n'est que le filet.
        // ⚠️ Jamais de bascule silencieuse en achat direct : changer le canal
        // sans l'accord du délégué enverrait l'argent ailleurs que prévu.
        if ($isMobileMoney && ! InteroperabiliteAccess::autorise($user)) {
            return InteroperabiliteAccess::refus();
        }

        // ⚠️ LA DESTINATION VIENT DU NUMÉRO ACTIF DE LA FICHE, PAS DE LA REQUÊTE.
        //
        // C'est le point de sécurité de tout ce parcours. Le numéro actif n'a pu le
        // devenir qu'après confirmation par un code SMS envoyé AU PRODUCTEUR (voir
        // OtpService). Le mobile transmet bien un numéro destinataire
        // (receiver_reference), mais on ne lui fait pas confiance sur parole : on
        // exige qu'il CORRESPONDE au numéro actif confirmé. Sans ce contrôle, un
        // délégué glisserait le sien à l'achat, et l'argent partirait chez lui.
        $mobileMoneyPhone = null;

        // La part versée sur le compte MOBILE MONEY du producteur. Renseignée pour
        // ce seul parcours ; NULL pour un achat direct.
        //
        // ⚠️ Pour un achat Mobile Money, l'argent NE PART PLUS sur le compte push
        // (voir le bloc de transfert plus bas, qui saute le push dans ce cas). On ne
        // fait qu'ENREGISTRER ce montant : le versement réel vers le Mobile Money se
        // fera quand l'API Panelys de cash-out existera.
        $depositAmount = null;

        if ($isMobileMoney) {
            // Le numéro a pu être confirmé (OTP) sur la fiche pré-enregistrée
            // avant l'arrivée de la carte : c'est le même producteur, même
            // téléphone. ⚠️ Passer par la relation, pas par la fiche reçue : la
            // recherche « phone OR id » peut tomber directement sur la carte.
            $activeNumber = $farmer->activeMobileMoneyNumber
                ?? ($farmer->hasCard() ? optional($farmer->preRegistration)->activeMobileMoneyNumber : null);

            // Pas de numéro actif = pas de destination confirmée. On refuse plutôt
            // que de laisser passer un achat « Mobile Money » qui n'irait nulle part.
            if (is_null($activeNumber)) {
                return response()->json([
                    'success' => false,
                    'message' => "Ce producteur n'a pas de numero Mobile Money actif confirme. "
                        . "Faites-lui confirmer un numero avant un achat Mobile Money.",
                    'meta' => []
                ], 400);
            }

            // Le numéro envoyé par le mobile doit être celui, confirmé, de la fiche.
            if (! $this->sameMobileMoneyNumber($request->get('receiver_reference'), $activeNumber->phone)) {
                return response()->json([
                    'success' => false,
                    'message' => "Le numero Mobile Money de l'achat ne correspond pas au numero "
                        . "actif confirme par le producteur.",
                    'meta' => []
                ], 400);
            }

            // On fige le numéro CONFIRMÉ (celui de la fiche), jamais la saisie brute.
            $mobileMoneyPhone = $activeNumber->phone;

            // Le mobile transmet, à l'achat, les infos de routage (préfixe pays,
            // point de vente) qui manqueront au versement Mobile Money. On les
            // complète sur le numéro actif pour qu'il soit « appelable » le jour venu.
            $this->fillMobileMoneyRoutingInfo($activeNumber, $request);

            // La part versée sur le compte Mobile Money, telle que le mobile l'a
            // calculée. Le reste de la répartition (espèces, carte push) est lu
            // juste en dessous, car il vaut pour LES DEUX parcours.
            $depositAmount = $request->get('deposit_amount');
        }

        // --------------------------------------------------------------------
        //  LA RÉPARTITION DU MONTANT DE L'ACHAT
        // --------------------------------------------------------------------
        //
        // Le mobile calcule la répartition et nous transmet chaque part. Le serveur
        // les ENREGISTRE telles quelles, sans les recalculer :
        //
        //   total_amount_purchase -> le montant TOTAL de l'achat.
        //   amount_cash           -> la part réglée en ESPÈCES (les DEUX parcours).
        //   amount_push           -> la part créditée sur la CARTE PUSH.
        //   deposit_amount        -> la part versée en MOBILE MONEY.
        //
        // ⚠️ LA PART ESPÈCES NE PORTE PAS LE MÊME NOM DES DEUX CÔTÉS.
        // Le mobile l'envoie sous « amount_cash », la colonne s'appelle
        // « cash_amount » : les mêmes mots, dans l'ordre inverse. Lire la requête
        // avec le nom de la COLONNE ne trouvait rien, et la part espèces n'était
        // jamais enregistrée.
        //
        // filled() plutôt que has() : un champ présent mais vide ne doit pas écraser
        // le repli par une chaîne vide. Un montant à ZÉRO, lui, compte bien comme
        // renseigné — c'est le cas d'un achat entièrement réglé en Mobile Money.
        //
        // Repli : si un mobile encore déployé n'envoie pas ce champ, on retombe sur
        // l'ancien calcul plus bas, plutôt que d'écrire NULL dans une colonne que
        // lisent les statistiques, le scoring et les exports.
        $totalAmountPurchase = $request->get('total_amount_purchase');
        $cashAmountSent = $request->filled('amount_cash') ? $request->get('amount_cash') : null;

        $purchase = Purchase::firstOrCreate(['reference_synchro' => $request->input('id')], [
            'reference' => $reference,
            //'farmer_id' => $request->get('farmer_id'),
            'farmer_id' => $farmer->id,
            'user_id' => $user->id,
            'amount_push' => $amountPush,
            'latitude' => $request->get('latitude'),
            'longitude' => $request->get('longitude'),
            'origin' => 'ONLINE',
            'type' => $request->get('type'),
            'year_id' => $year->id,
            'certifications' => $request->get('certifications'),
            'setbc_reference' => $reference,
            // Le canal tel que le mobile le nomme (« MOBILE MONEY » ou rien), et —
            // pour un achat Mobile Money — la destination exacte des fonds, figée
            // ici. Le producteur pourra changer de numéro plus tard : cette photo
            // dira toujours où CET achat est parti.
            'gateway' => $isMobileMoney ? Purchase::GATEWAY_MOBILE_MONEY : null,
            'mobile_money_phone' => $mobileMoneyPhone,
            // La part Mobile Money : enregistrée, pas encore versée. Elle reste NULL
            // sur un achat direct, où elle n'aurait aucun sens.
            'deposit_amount' => $depositAmount,
            // Le montant total de l'achat, lui, vaut pour les deux parcours.
            'total_amount_purchase' => $totalAmountPurchase,
            'created_at' => Carbon::now()->format('Ymd H:i'),
            'updated_at' => Carbon::now()->format('Ymd H:i')

        ]);

        $redis_key = 'achats:' . $purchase->id;
        Redis::set($redis_key, json_encode($request->all()));

        $quantity = 0;
        $amount = 0;
        $total = 0;

        // Collect all sealed codes from current purchase
        $currentSealedCodes = [];
        foreach (json_decode($request->get('weights')) as $item) {
            $currentSealedCodes[] = $item->code;
        }

        // Check for duplicate sealed codes in previous purchases
        $duplicateSealedCodes = PurchaseItem::whereIn('code', $currentSealedCodes)
            ->where('purchase_id', '!=', $purchase->id)
            ->pluck('code')
            ->toArray();

        foreach (json_decode($request->get('weights')) as $item) {
            $total += $year->price * ($item->weight);
            $purchaseItem = PurchaseItem::create([
                'purchase_id' => $purchase->id,
                'code' => $item->code,
                'weight' => number_format((float) ($item->weight), 2, '.', ''),
                'amount' => $year->price * ($item->weight),
                'created_at' => Carbon::now()->format('Ymd H:i'),
                'updated_at' => Carbon::now()->format('Ymd H:i')
            ]);

            $this->createSealed($user, $item->code, $purchaseItem);

            $quantity += $item->weight;
            $amount += $year->price * ($item->weight);
        }

        // Queue email notification if duplicates found
        // if (!empty($duplicateSealedCodes)) {
        //     try {
        //         $purchaseDate = Carbon::now()->format('d/m/Y à H:i');
        //         $delegateName = $user->lastname . ' ' . $user->firstname;
        //         $agribusinessEmail = $user->agribusiness->email ?? null;

        //         if ($agribusinessEmail) {
        //             Mail::to($agribusinessEmail)
        //                 ->cc([
        //                     'i.fleifel@push-ci.com',
        //                     'e.botcheme@push-ci.com',
        //                     's.ehui@push-ci.com',
        //                     'a.nadou@push-ci.com'
        //                 ])
        //                 ->queue(new DuplicateSealedMail($duplicateSealedCodes, $purchaseDate, $delegateName));

        //             Log::info('Duplicate sealed notification queued', [
        //                 'purchase_id' => $purchase->id,
        //                 'duplicate_codes' => $duplicateSealedCodes,
        //                 'agribusiness_email' => $agribusinessEmail
        //             ]);
        //         }
        //     } catch (Exception $e) {
        //         Log::error('Failed to queue duplicate sealed notification: ' . $e->getMessage(), [
        //             'purchase_id' => $purchase->id,
        //             'duplicate_codes' => $duplicateSealedCodes
        //         ]);
        //     }
        // }

        // --------------------------------------------------------------------
        //  CE QUE LE PRODUCTEUR A REÇU EN ESPÈCES
        // --------------------------------------------------------------------
        //
        // La part espèces est désormais TRANSMISE par le mobile, pour les deux
        // parcours, sous le nom « amount_cash » (voir sa lecture plus haut).
        //
        // Le repli « total − amount_push » ne sert plus qu'aux mobiles encore
        // déployés qui n'envoient pas encore ce champ. ⚠️ Il ne vaut QUE pour un
        // achat direct : sur un parcours Mobile Money la carte push n'est jamais
        // créditée, amount_push y vaut 0, et la soustraction rendrait le total de
        // l'achat. Sans part espèces transmise, on préfère donc 0 à un montant faux.
        if (! is_null($cashAmountSent)) {
            $cash_amount = $cashAmountSent;
        } elseif ($isMobileMoney) {
            $cash_amount = 0;
        } else {
            $cash_amount = $total - $amountPush;
        }

        $id = $purchase->id;
        $sql = "UPDATE purchases
        SET cash_amount = ?
        WHERE id = ?";

        DB::update($sql, [$cash_amount, $id]);


        // $purchase->cash_amount = $cash_amount;
        // $purchase->save();

        $posId = $user->agribusiness->pos_id;
        $senderNumber = $user->username_panelys;

        $metadata = json_encode($purchase);
        $metadata = json_decode($metadata);
        $now = Carbon::now()->format('Ymd H:i:s');

        $metadata->created_at = $now;
        $metadata->updated_at = $now;
        isset($metadata->purchase_items) && is_array($metadata->purchase_items) && array_map(fn($item) => [$item->created_at = Carbon::now()->format('Ymd H:i:s'), $item->updated_at = Carbon::now()->format('Ymd H:i:s')], $metadata->purchase_items);
        $metadata = json_encode($metadata);

        // Paiements Push coupés depuis le portail développeur : tout ce qui
        // devait passer par Push (carte en total ou mixte, Mobile Money) échoue
        // sans appeler Panelys et part dans paiement_failed, relançable une fois
        // les paiements rétablis. Un achat tout en espèces n'est pas concerné.
        $bloqueParInterrupteur = ($isMobileMoney || $amountPush > 0) && PushPaymentSwitch::isDisabled();

        if ($bloqueParInterrupteur) {
            $result = PushPaymentSwitch::failureResult();
        } elseif ($isMobileMoney) {
            // ACHAT MOBILE MONEY : dépôt sur le compte push du producteur PUIS
            // transfert Mobile Money automatique, via l'API partenaire Panelys
            // (parcours interop « farmer payout » : dépôt par matricule + cash-out
            // vers l'agrégateur). Remplace l'ancienne simulation, l'API de
            // versement existant désormais.
            //
            // Le numéro destinataire est $mobileMoneyPhone : le numéro CONFIRMÉ par
            // OTP de la fiche producteur, jamais la saisie brute (contrôle fait plus
            // haut). L'opération est tracée dans farmer_payouts avec la même
            // machine d'états que l'API /farmer-payouts : si le volet Mobile Money
            // échoue après un dépôt réussi, elle reste relançable par
            // /farmer-payouts/{id}/retry sans rejouer le dépôt.
            /**
             * ================================================================
             *  ⚠️ ON NE REVERSE JAMAIS PLUS QUE CE QU'ON A DÉPOSÉ
             * ================================================================
             *
             * Le dépôt et le versement sont les deux mouvements du MÊME argent :
             * il entre sur le compte du producteur, puis il en ressort vers son
             * Mobile Money. Le second ne peut donc pas dépasser le premier.
             *
             * Cette ligne lisait « payout_amount » dans la requête. Sur un achat
             * MIXTE, le mobile y envoie le TOTAL de l'achat, pas la part Mobile
             * Money. Constaté en QA sur un achat de 28 000 réglé 8 000 en
             * espèces et 20 000 en Mobile Money :
             *
             *     depositAmount : 20000     ce qui entre
             *     payoutAmount  : 28000     ce qui sort      (!)
             *
             * Panelys a accepté. Le producteur a touché 28 000 sur son téléphone
             * PLUS 8 000 en espèces, soit 36 000 pour un achat de 28 000. Huit
             * mille francs créés à chaque achat mixte, sous un « Opération
             * effectuée avec succès ».
             *
             * Un montant venu du CLIENT qui décide combien d'argent sort d'un
             * compte se recalcule côté serveur, il ne se recopie pas. On verse
             * donc ce qu'on a déposé, et « payout_amount » n'est plus lu.
             */
            $payoutAmount = (int) $depositAmount;

            $attributes = [
                'farmer_id' => $farmer->id,
                'matricule' => $farmer->identifier,
                'delegue_id' => $user->id,
                'sender_number' => \App\Models\FarmerPayout::normalizeSenderNumber($senderNumber),
                'pos_id' => (int) $posId,
                'deposit_amount' => (int) $depositAmount,
                'payout_amount' => $payoutAmount,
                'receiver_prefix' => $request->get('receiver_prefix') ?: '225',
                'receiver_reference' => $mobileMoneyPhone,
                'gateway' => \App\Models\FarmerPayout::GATEWAY_MOBILE_MONEY,
                'transaction_reason' => "Achat {$reference}",
            ];

            // L'envoi vit dans un service : le MÊME code sert à la relance d'un
            // paiement (/payment-retry). Deux copies d'un code qui verse de
            // l'argent, ce sont deux occasions de diverger.
            $payout = app(\App\Services\MobileMoney\FarmerPayoutLauncher::class)->envoyer($attributes);

            // L'achat est PAYÉ dès que le DÉPÔT a abouti : l'argent du producteur
            // est sécurisé sur son compte push. Le volet Mobile Money suit sa
            // propre machine d'états (règlement asynchrone, retry possible).
            $depositOk = \App\Services\MobileMoney\FarmerPayoutLauncher::depotAbouti($payout);

            if ($depositOk) {
                $result = ['success' => true, 'data' => ['transactionId' => $payout->deposit_reference ?: $reference]];
            } else {
                $result = [
                    'success' => false,
                    'message' => 'UV transfer to the farmer failed.',
                    'data' => ['msg' => $payout->panelys_message ?: 'Depot Mobile Money refuse.'],
                ];
            }
            Log::info('Achat Mobile Money -> farmer payout #'.$payout->id.' state '.$payout->state.' | '.$payout->panelys_code.' '.$payout->panelys_message);
        } elseif ($amountPush > 0) {
            try {
                $result = PanelysPush::transferByMatricule($amountPush, $posId, $senderNumber, $farmer->identifier, $reference, $metadata);
                Log::info(json_encode($result));
            } catch (Exception $e) {
                $errorReason = $e->getMessage();
            }
        } else {
            $result = ['success' => true, 'data' => ['transactionId' => $reference]];
        }

        // ------------------------------------------------------------------
        //  SORT INCONNU : NI PAYÉ, NI ÉCHOUÉ
        // ------------------------------------------------------------------
        //
        // Push n'a pas répondu (délai dépassé, 5xx) ou a répondu sans trancher,
        // et la relecture de son état n'a rien donné non plus. Marquer l'achat
        // en échec ici, c'est inviter le délégué à relancer un paiement qui a
        // peut-être abouti. La ligne part donc « en vérification » : la relance
        // est bloquée et push:reconcile-unknown-payments tranchera. Pour un
        // achat Mobile Money, l'équivalent est une opération restée SENT.
        $resultatInconnu = DepositOutcomeResolver::estInconnu($result)
            || ($isMobileMoney && isset($payout) && $payout->state === \App\Models\FarmerPayout::STATE_SENT);



        if (is_array($result) && $result['success']) {

            $reference = $result['data']['transactionId'];
            // Purchase::find($purchase->id)->update(['reference' => $reference, 'status' => 'PAYE', 'updated_at' => Carbon::now()->format('Ymd H:i')]);

            $purchase = Purchase::find($purchase->id);
            $purchase->reference = $reference;
            $purchase->status = 'PAYE';

            /**
             * On passe un objet Carbon, et NON une chaîne pré-formatée.
             *
             * Avant, cette ligne écrivait Carbon::now()->format('Ymd H:0:0'), soit
             * la chaîne « 20260717 08:0:0 ». C'est le format de SQL Server, qui
             * l'accepte — mais MySQL le REJETTE (« Incorrect datetime value »).
             * L'achat partait donc en erreur 500 sur toute machine de
             * développement : plus aucun achat ne pouvait aboutir en local.
             *
             * Pourquoi updated_at, juste en dessous, ne posait pas le même
             * problème ? Parce que le modèle de base (App\Models\Model) définit un
             * mutateur setUpdatedAtAttribute() qui reparse et reformate la valeur
             * selon le moteur. date_paiement, lui, n'a aucun mutateur : la chaîne
             * partait telle quelle.
             *
             * En passant un Carbon, c'est Laravel qui formate la valeur au moment de
             * la requête, avec le format du moteur réellement connecté. Le code
             * devient portable sans le savoir.
             *
             * startOfHour() préserve le comportement EXACT d'avant : « H:0:0 »
             * signifiait déjà minutes et secondes à zéro, donc une date de paiement
             * tronquée à l'heure. Même instant, écrit correctement.
             */
            $purchase->date_paiement = Carbon::now()->startOfHour();
            $purchase->updated_at = Carbon::now()->format('Ymd H:0:0');
            $purchase->save();

            $date = Carbon::now()->format('Ymd H:i');

            try {

                //$addresses = [$farmer->phone, '0748900455', '0709851750'];
                if (env('APP_ENV') == 'qa') {
                    $addresses = ['0710245525'];
                } else {
                    $addresses = [$farmer->phone];
                }
                $content = "Recu d'achat {$year->speculation->speculation_name}\n Quantite net: $quantity Kg\n Montant net paye: $amount XOF\n Ref: $reference\n Date: $date\n Agent: {$user->lastname} {$user->firstname}";
                //Sms::send($addresses, $content);
                SendSmsJob::dispatch($addresses, $content)->onQueue('sms');
            } catch (Exception $e) {
                Log::error($e->getMessage());
            }

            return response()->json([
                'success' => true,
                'message' => 'Purchase successfully created.',
                'data' => Purchase::with('farmer', 'user', 'purchaseItems', 'year.speculation')
                    ->where('id', '=', $purchase->id)
                    ->first(),
                'meta' => []
            ], 200);
        } else {

            /**
             * ⚠️ SUR UN ACHAT MOBILE MONEY, « amount_push » VAUT ZÉRO.
             *
             * Rien ne transite par le compte push : tout passe par le dépôt. Le
             * montant en jeu est donc « deposit_amount ». Sans cette distinction,
             * l'écran des paiements en échec affichait « 0 FCFA » pour un achat de
             * 14 000 — un chiffre parfaitement lisible, et faux. Personne n'aurait
             * su ce qu'il y avait à récupérer.
             *
             * Le destinataire suit la même règle : c'est le numéro Mobile Money
             * visé, pas le téléphone de la fiche producteur. Les deux diffèrent
             * souvent, et c'est le premier que l'on rappelle pour comprendre.
             */
            $montantEnEchec = $isMobileMoney ? (int) $depositAmount : $amountPush;
            $destinataireEnEchec = $isMobileMoney ? ($mobileMoneyPhone ?: $farmer->phone) : $farmer->phone;

            $paiementFailed = PaiementFailed::updateOrCreate(['reference' => $reference], [
                'pos_id' => $posId,
                'sender' => $senderNumber,
                'receiver' => $destinataireEnEchec,
                'amount' => $montantEnEchec,
                'type' => 'ONLINE',
                'reference' => $reference,
                'pending_verification' => $resultatInconnu,
                'reason' => $resultatInconnu
                    ? PaiementFailed::MOTIF_VERIFICATION
                    : ((is_array($result) && is_array($result['data']) && array_key_exists('msg', $result['data'])) ? $result['data']['msg'] : json_encode($errorReason)),
                'user_id' => $user->id,
                'created_at' => Carbon::now()->format('Ymd H:i:s'),
                'updated_at' => Carbon::now()->format('Ymd H:i:s')
            ]);

            $purchase = Purchase::find($purchase->id);
            $purchase->status = 'IMPAYE';
            $purchase->updated_at = Carbon::now()->format('Ymd H:i');
            $purchase->save();



            /**
             * Le SMS annonce LE MONTANT EN ECHEC, pas le credit carte.
             *
             * Cet appel passait « $amountPush », qui vaut ZERO sur un achat
             * Mobile Money : rien ne transite par le compte push, tout passe par
             * le depot. Le producteur et l'agent recevaient donc « Le paiement de
             * 0 XOF a echoue » pour un achat de 14 000 — un message parfaitement
             * lisible, et faux, sur lequel personne ne pouvait agir.
             *
             * Meme correction que pour la ligne des paiements en echec, quelques
             * lignes plus haut : le montant retenu suit le canal de l'achat. La
             * valeur est deja calculee, il suffisait de la reprendre.
             */
            // Pas de SMS « a echoue » tant que le sort est inconnu : le producteur a
            // peut-être été payé. Le reçu, ou l'échec, partira de la réconciliation.
            if (! $resultatInconnu) {
                $this->sendPurchasePaymentFailedSms($quantity, $montantEnEchec, $farmer, $user, $year);
            }

            if (!$paiementFailed) {
                return response()->json([
                    'success' => false,
                    'message' => 'Une erreur s\'est produite, veuillez réessayer.',
                    'data' => Purchase::with('farmer', 'user', 'purchaseItems', 'year.speculation')
                        ->where('id', '=', $purchase->id)
                        ->first(),
                    'meta' => []
                ], 400);
            }

            return response()->json([
                'success' => false,
                'message' => $resultatInconnu
                    ? 'Paiement en cours de verification chez Panelys : la pesee a bien ete enregistree. Le paiement sera mis a jour automatiquement, ne le relancez pas pour le moment.'
                    : ($bloqueParInterrupteur
                        ? PushPaymentSwitch::MESSAGE . ' La pesée a bien été enregistrée. Vous pourrez relancer le paiement dans le menu <<Paiement en attente>> une fois les paiements rétablis.'
                        : 'Echec de paiement, la pesée a bien été enregistrée. Veuillez réessayer le paiement dans le menu <<Paiement en attente.>>'),
                'pending_verification' => $resultatInconnu,
                'data' => Purchase::with('farmer', 'user', 'purchaseItems', 'year.speculation')
                    ->where('id', '=', $purchase->id)
                    ->first(),
                'meta' => []
            ], 400);
        }
    }



    private function sendPurchasePaymentFailedSms($quantity, $amount, $farmer, $agent, $year)
    {
        try {
            $addresses = [$agent->phone, $farmer->phone];

            // ⚠️ AUCUN CARACTÈRE ACCENTUÉ DANS UN SMS, COMME PARTOUT AILLEURS ICI.
            //
            // Les accents sortent de l'alphabet GSM-7 et forcent l'encodage UCS-2,
            // qui fait tomber la capacité de 153 à 67 caractères par segment
            // concaténé. Ce message en fait 178 : il part en 2 segments sans
            // accents, en 3 avec — un segment facturé de plus à chaque paiement en
            // échec, et un rendu incertain sur les combinés anciens. C'est la
            // raison pour laquelle tous les autres SMS du projet écrivent
            // « Recu d'achat », « Quantite net » ou « a echoue ».
            $content = "Le paiement de $amount XOF ($quantity Kg de {$year->speculation->speculation_name}) du producteur {$farmer->lastname} {$farmer->firstname} (Matricule: {$farmer->identifier}) a echoue. Veuillez contacter le delegue qui a effectue l'achat pour une relance.";
            //Sms::send($addresses, $content);
            SendSmsJob::dispatch($addresses, $content);
        } catch (Exception $e) {
            Log::error($e->getMessage());
        }
    }

    private function createSealed($user, $code, $purchaseItem)
    {
        app(SealedUsage::class)->markUsed($user, (string) $code, optional($purchaseItem)->id);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     * @throws Exception
     */
    public function storeFromSms(Request $request)
    {
        app(SealedFormatPolicy::class)->assertItems($request->get('weights'), $request->user()->agribusiness);

        $reference = $this->generateRef();

        $user = $request->user();
        //$farmer = Farmer::where('id', '=', $request->get('farmer_id'))->orWhere('identifier', '=', $request->get('farmer_id'))->first();
        //$farmer = Farmer::where('phone', '=', $request->get('phone'))->orWhere('id', $request->get('farmer_id'))->first();

        $farmerPhone = Farmer::where('phone', $request->get('phone'))->first();
        $farmerId = Farmer::where('identifier', $request->get('farmer_id'))->orWhere('id', $request->get('farmer_id'))->first();

        if (!is_null($farmerPhone)) {
            $farmer = $farmerPhone;
        } elseif (!is_null($farmerId)) {
            $farmer = $farmerId;
        } elseif ($retenu = app(PreEnregistrementsEnAttente::class)->creerPourAchat($request->get('farmer_id'), $user)) {
            // Refusé à la synchro pour la limite : créé à son achat (voir store()).
            $farmer = $retenu;
        } else {
            // 404 et non 200 : sur un 200, le terminal croit l'achat envoyé et
            // l'efface. Sur un 4xx (hors 429) il le garde pour le renvoyer.
            return response()->json([
                'success' => false,
                'message' => 'Ce producteur n\'existe pas',
            ], 404);
        }

        $farmer = PurchaseFarmerResolver::resolve($farmer);

        // If farmer not found by phone or ID, check Redis for synced farmer
        if (!$farmer && $request->get('farmer_id')) {
            $redisKey = "Farmer:sync:{$request->get('farmer_id')}";
            $phoneFromRedis = \Illuminate\Support\Facades\Redis::get($redisKey);

            if ($phoneFromRedis) {
                // Try to find farmer by the phone number from Redis
                $farmer = Farmer::where('phone', $phoneFromRedis)->first();
            }
        }

        $speculation = Speculation::where('speculation_name', $request->get('speculation_name'))->first(); //send specualation_name instead of year_id from mobile

        // If no speculation found, use Cacao as default
        if (!$speculation) {
            $speculation = Speculation::where('speculation_name', 'Cacao')->first();
        }

        // If still no speculation found, return error
        if (!$speculation) {
            return response()->json([
                'success' => false,
                'message' => 'Aucune spéculation trouvée.',
            ], 400);
        }

        $year = Year::where('speculation_id', $speculation->id)->where('state', '1')->first();

        if (!$year) {
            return response()->json([
                'success' => false,
                'message' => 'Aucune année active trouvée pour la spéculation ' . $speculation->speculation_name . '.',
            ], 400);
        }
        // Dates du terminal bornées (voir Support\DateTerminal) : un achat ne peut
        // être ni antidaté avant la campagne ou de plus de 30 jours, ni postdaté.
        $contexteDate = ['id' => $request->input('id'), 'user_id' => $user->id];

        $checkPurchase = Purchase::where('reference_synchro', '=', $request->input('id'))->first();
        if (!is_null($checkPurchase)) {
            // Vérifier si l'achat est lié au bon producteur
            if ($checkPurchase->farmer_id != $farmer->id) {
                // L'achat existe mais est lié à un mauvais producteur
                // Mettre à jour avec le bon producteur
                $checkPurchase->update(['farmer_id' => $farmer->id]);

                // Si l'achat n'a pas d'items ou est IMPAYE, le mettre à jour complètement
                if ($checkPurchase->purchaseItems()->count() == 0 || $checkPurchase->status == 'IMPAYE') {
                    // Mettre à jour l'achat incomplet
                    $quantity = 0;
                    $amount = 0;
                    $total = 0;
                    foreach ($request->get('weights') as $item) {
                        $total += $year->price * ($item['weight']);

                        $purchaseItem = PurchaseItem::create([
                            'purchase_id' => $checkPurchase->id,
                            'code' => $item['code'],
                            'weight' => number_format((float) ($item['weight']), 2, '.', ''),
                            'amount' => $year->price * ($item['weight'])
                        ]);

                        $this->createSealed($user, $item['code'], $purchaseItem);

                        $quantity += ($item['weight']);
                        $amount += $year->price * ($item['weight']);
                    }

                    $amountPush = (int) $request->get('amount_push');
                    $cash_amount = $total - $amountPush;

                    $checkPurchase->update([
                        'latitude' => $request->get('latitude'),
                        'longitude' => $request->get('longitude'),
                        'cash_amount' => $cash_amount,
                        'type' => $request->get('type'),
                        'certifications' => $request->get('certifications'),
                        'setbc_reference' => $reference,
                        'updated_at' => DateTerminal::lire($request->get('updated_at'), $year, $contexteDate),
                    ]);

                    return response()->json([
                        'success' => true,
                        'message' => "La mise a jour de l'achat a bien été effectué.",
                        'meta' => []
                    ], 200);
                } else {
                    // L'achat est complet mais on a corrigé le producteur
                    return response()->json([
                        'success' => true,
                        'message' => "L'achat a été mis à jour avec le bon producteur.",
                        'meta' => []
                    ], 200);
                }
            } else {
                // L'achat est déjà lié au bon producteur
                if ($checkPurchase->purchaseItems()->count() == 0 || $checkPurchase->status == 'IMPAYE') {
                    // Mettre à jour l'achat incomplet
                    $quantity = 0;
                    $amount = 0;
                    $total = 0;
                    foreach ($request->get('weights') as $item) {
                        $total += $year->price * ($item['weight']);

                        $purchaseItem = PurchaseItem::create([
                            'purchase_id' => $checkPurchase->id,
                            'code' => $item['code'],
                            'weight' => number_format((float) ($item['weight']), 2, '.', ''),
                            'amount' => $year->price * ($item['weight'])
                        ]);

                        $this->createSealed($user, $item['code'], $purchaseItem);

                        $quantity += ($item['weight']);
                        $amount += $year->price * ($item['weight']);
                    }

                    $amountPush = (int) $request->get('amount_push');
                    $cash_amount = $total - $amountPush;

                    $checkPurchase->update([
                        'latitude' => $request->get('latitude'),
                        'longitude' => $request->get('longitude'),
                        'cash_amount' => $cash_amount,
                        'type' => $request->get('type'),
                        'certifications' => $request->get('certifications'),
                        'setbc_reference' => $reference,
                        'updated_at' => DateTerminal::lire($request->get('updated_at'), $year, $contexteDate),
                    ]);

                    return response()->json([
                        'success' => true,
                        'message' => "La mise a jour de l'achat a bien été effectué.",
                        'meta' => []
                    ], 200);
                } else {
                    // L'achat est complet avec le bon producteur
                    return response()->json([
                        'success' => true,
                        'message' => 'L\'achat a déjà été effectué.',
                        'meta' => []
                    ], 200);
                }
            }
        }

        $amountPush = (int) $request->get('amount_push');

        if (is_float($amountPush)) {
            return response()->json([
                'success' => false,
                'message' => 'Le format du montant est incorrect.',
                'meta' => []
            ], 400);
        }

        $purchaseSms = PurchaseSms::where('reference', '=', $request->input('id'))->first();

        $purchase = Purchase::firstOrCreate(['reference_synchro' => $request->input('id')], [
            'reference' => (!is_null($purchaseSms) && $purchaseSms->reference_panelys) ? $purchaseSms->reference_panelys : $reference,
            'farmer_id' => $farmer->id,
            'user_id' => $user->id,
            'amount_push' => $amountPush,
            'latitude' => $request->get('latitude'),
            'longitude' => $request->get('longitude'),
            'origin' => 'OFFLINE',
            'type' => $request->get('type'),
            'year_id' => $year->id,
            'certifications' => $request->get('certifications'),
            'created_at' => DateTerminal::lire($request->get('created_at'), $year, $contexteDate),
            'updated_at' => DateTerminal::lire($request->get('updated_at'), $year, $contexteDate),
            'setbc_reference' => $reference
        ]);

        $quantity = 0;
        $amount = 0;
        $total = 0;
        foreach ($request->get('weights') as $item) {

            $total += $year->price * ($item['weight']);

            $purchaseItem = PurchaseItem::create([
                'purchase_id' => $purchase->id,
                'code' => $item['code'],
                'weight' => number_format((float) ($item['weight']), 2, '.', ''),
                'amount' => $year->price * ($item['weight'])
            ]);

            $this->createSealed($user, $item['code'], $purchaseItem);

            $quantity += ($item['weight']);
            $amount += $year->price * ($item['weight']);
        }

        $cash_amount = $total - $amountPush;

        $id = $purchase->id;

        $sql = "UPDATE purchases
        SET cash_amount = ?
        WHERE id = ?";

        DB::update($sql, [$cash_amount, $id]);

        // $purchase->cash_amount = $cash_amount;
        // $purchase->save();

        $posId = $user->agribusiness->pos_id;
        $senderNumber = $user->username_panelys;

        $this->createOrUpdatePaymentInfo($request, $posId, $senderNumber, $quantity, $amount, $purchase, $user, $farmer, $year, 'OFFLINE', $reference);

        if (!$purchase) {
            return response()->json([
                'success' => false,
                'message' => 'Une erreur s\'est produite.',
                'meta' => []
            ], 400);
        }

        return response()->json([
            'success' => true,
            'message' => 'Purchase successfully created.',
            'meta' => []
        ], 200);
    }

    private function createOrUpdatePaymentInfo($request, $posId, $senderNumber, $quantity, $amount, $purchase, $user, $farmer, $year, $type, $reference)
    {
        $errorReason = null;
        $result = null;
        $reference = $reference;
        $amountPush = (int) $request->get('amount_push');

        if ($amountPush == 0) {
            Purchase::find($purchase->id)->update([
                'status' => 'PAYE',
                'date_paiement' => Carbon::now()->startOfHour(), // formaté par Purchase::setDatePaiementAttribute (MySQL et SQL Server)
                'updated_at' => Carbon::now()->format('Ymd H:i')
            ]);
            return;
        }

        /**
         * ⚠️ LE PAIEMENT SMS SE CHERCHE PAR L'ID DU TERMINAL, PAS PAR $reference.
         *
         * Le SMS du terminal (« numéro|id,téléphone,montant,... ») enregistre
         * purchase_sms sous l'id terminal — c'est aussi la clé que relit la
         * relance (PaiementController, reference = purchases.reference_synchro).
         * On cherchait ici sous $reference, la référence que storeFromSms VIENT
         * de générer : introuvable par construction. Un achat déjà payé par SMS
         * repartait donc en virement Push à la synchro : double débit du délégué.
         *
         * On garde la recherche sous $reference pour les lignes écrites par
         * l'ancien code (échecs de virement enregistrés sous cette référence).
         */
        $referenceSynchro = (string) $request->input('id');
        $purchaseSms = PurchaseSms::whereIn('reference', array_filter([$referenceSynchro, $reference]))->first();
        if ($purchaseSms) {
            PurchaseSms::where('id', $purchaseSms->id)->update(['purchase_id' => $purchase->id]);
            if ($purchaseSms->reference_panelys && $purchaseSms->status == 'PAYE') {
                Purchase::find($purchase->id)->update([
                    'reference' => $purchaseSms->reference_panelys,
                    'status' => 'PAYE',
                    'date_paiement' => Carbon::now()->startOfHour(), // formaté par Purchase::setDatePaiementAttribute (MySQL et SQL Server)
                    'updated_at' => Carbon::now()->format('Ymd H:i:s'),

                ]);
            } else {
                // Paiement SMS connu mais pas confirmé : on ne vire RIEN (le SMS a
                // pu débiter le délégué) et on laisse la main au support.
                Log::warning('Synchro offline : paiement SMS non confirmé, aucun virement Push lancé.', [
                    'id' => $referenceSynchro,
                    'purchase_id' => $purchase->id,
                    'user_id' => $user->id,
                ]);
            }
        } elseif (PushPaymentSwitch::isDisabled()) {
            // Paiements Push coupés : même chemin qu'un transfert refusé
            // (paiement_failed, achat IMPAYE), sans appeler Panelys.
            $result = PushPaymentSwitch::failureResult();
        } else {
            try {
                $result = PanelysPush::transferByMatricule($amountPush, $posId, $senderNumber, $farmer->identifier, $reference);
            } catch (Exception $e) {
                $errorReason = $e->getMessage();
            }
        }

        if (is_null($purchaseSms)) {

            if (is_array($result) && $result['success']) {
                $reference = $result['data']['transactionId'];
                Purchase::find($purchase->id)->update([
                    'reference' => $reference,
                    'status' => 'PAYE',
                    'date_paiement' => Carbon::now()->startOfHour(), // formaté par Purchase::setDatePaiementAttribute (MySQL et SQL Server)
                    'updated_at' => Carbon::now()->format('Ymd H:i:s')
                ]);

                $paiementFailed = PaiementFailed::where('reference', '=', $reference)->first();
                if ($paiementFailed) {
                    PaiementFailed::find($paiementFailed->id)->update(['status' => 'PAYE', 'updated_at' => Carbon::now()->format('Ymd H:i:s')]);
                    $paiementFailed->delete();
                }

                $date = Carbon::now()->format('Ymd H:i');

                try {
                    $addresses = [$farmer->phone];
                    $content = "Recu d'achat {$year->speculation->speculation_name}\n Quantite net: $quantity Kg\n Montant net paye: $amount XOF\n Ref: $reference\n Date: $date\n Agent: {$user->lastname} {$user->firstname}";
                    //Sms::send($addresses, $content);
                    SendSmsJob::dispatch($addresses, $content);
                } catch (Exception $e) {
                    Log::error($e->getMessage());
                }
            } else {

                // Sort inconnu (Push muet ou indecis) : la ligne part en verification,
                // le reconciliateur tranchera ; pas de SMS d'echec tant qu'on ne sait pas.
                $resultatInconnu = DepositOutcomeResolver::estInconnu($result);

                PaiementFailed::updateOrCreate(['reference' => $reference], [
                    'pos_id' => $posId,
                    'sender' => $senderNumber,
                    'receiver' => $farmer->phone,
                    'amount' => $amountPush,
                    'type' => $type,
                    'reference' => $reference,
                    'reason' => $resultatInconnu
                        ? PaiementFailed::MOTIF_VERIFICATION
                        : (is_array($result) && is_array($result['data']) && array_key_exists('msg', $result['data']) ? $result['data']['msg'] : json_encode($errorReason)),
                    'user_id' => $user->id,
                    'pending_verification' => $resultatInconnu,
                ]);

                // quantity, user_id et year_id sont NOT NULL dans purchase_sms :
                // sans eux l'insertion levait une erreur APRÈS l'écriture de
                // paiement_failed, et l'achat restait au statut NULL (500 au mobile).
                // Sous l'id terminal : c'est sous cette clé que la relance
                // (PaiementController) met la ligne à PAYE une fois le virement
                // repassé. Sous $reference, elle restait EN ATTENTE pour toujours.
                PurchaseSms::create([
                    'reference' => $referenceSynchro !== '' ? $referenceSynchro : $reference,
                    'purchase_id' => $purchase->id,
                    'status' => 'EN ATTENTE',
                    'amount_push' => $amountPush,
                    'quantity' => (int) $quantity,
                    'user_id' => $user->id,
                    'year_id' => $year->id,
                ]);

                Purchase::find($purchase->id)->update(['status' => 'IMPAYE', 'updated_at' => Carbon::now()->format('Ymd H:i:s')]);

                if (! $resultatInconnu) {
                    $this->sendPurchasePaymentFailedSms($quantity, $amountPush, $farmer, $user, $year);
                }
            }
        }
    }

    /**
     * @param Request $request
     * @param $id
     * @return JsonResponse
     */
    public function findUserLastPurchase(Request $request, $id)
    {
        $data = Purchase::with('user', 'farmer', 'purchaseItems')
            ->whereHas('user', function ($q) use ($id) {
                $q->where('id', '=', $id);
            })
            ->latest('created_at')
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Purchase detail successfully returned.',
            'data' => $data
        ], 200);
    }

    /**
     * @param Request $request
     * @param $code
     * @return JsonResponse
     *
     */
    public function findByCode(Request $request, $code)
    {
        app(SealedFormatPolicy::class)->assertCodes([(string) $code], $request->user()->agribusiness);

        /* 1 - Recupérer le chargementId depuis la request
           2 - Mise à jour du statut de chargement à active
           3 - vérifier le statut du scellé
            3.1 - Si le scellé n'est pas utilisé pendant un achat (rejeté)
            3.2 - Si le scellé est déjà utilisé pendant un chargement (rejeté)
            3.3 - Si le scellé est déjà utilisé pendant un achat et est pas utilisé pendant un chargement
           4 - Créer un chargementItem avec le scellé
           5 - Liée le scellé au chargement
           6 - retourner une reponse au mobile

           */
        //dd($request->all());
        $data = Purchase::with(['user', 'farmer', 'purchaseItems'])
            ->whereHas('purchaseItems', function (Builder $q) use ($code) {
                $q->where('code', '=', $code);
            })->first();

        //dd($data);

        if (is_null($data) || empty($data)) {
            \Log::warning('Sealed not used in any purchase', [
                'sealed_code' => $code,
                'user_id' => auth()->user()->id
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Ce scellé n\'a pas été utilisé pour un achat.',
                'data' => $data
            ], 400);
        }

        // Un même scellé peut figurer sur plusieurs achats (achat de demi-sacs),
        // mais le poids cumulé de toutes ses lignes ne peut pas dépasser un sac.
        $lignesDuScelle = PurchaseItem::where('code', '=', $code)
            ->selectRaw('COUNT(*) as nb, COALESCE(SUM(weight), 0) as poids')
            ->first();

        if ((float) $lignesDuScelle->poids > self::POIDS_MAX_PAR_SCELLE) {
            \Log::warning('Sealed total weight exceeds maximum', [
                'sealed_code' => $code,
                'purchase_items_count' => (int) $lignesDuScelle->nb,
                'total_weight' => (float) $lignesDuScelle->poids,
                'max_weight' => self::POIDS_MAX_PAR_SCELLE,
                'user_id' => auth()->user()->id
            ]);

            return response()->json([
                'success' => false,
                'message' => (int) $lignesDuScelle->nb > 1
                    ? 'Scellé rejeté : il figure sur plusieurs achats (poids cumulé supérieur à ' . self::POIDS_MAX_PAR_SCELLE . ' kg). Veuillez contacter le support SNT pour le remplacer.'
                    : 'Scellé rejeté : son poids dépasse ' . self::POIDS_MAX_PAR_SCELLE . ' kg. Veuillez contacter le support SNT pour le remplacer.',
                'data' => null
            ], 400);
        }

        // Un sac acheté avant la création de son lot n'a pas de scellé en base :
        // on le recrée si son code est conforme, comme à l'achat.
        $sealedUsage = app(SealedUsage::class);
        $sealed = $sealedUsage->findOrCreateForPurchasedCode((string) $code, $request->user()->agribusiness);

        if (!$sealed) {
            \Log::warning('Sealed not found in database', [
                'sealed_code' => $code,
                'user_id' => auth()->user()->id
            ]);

            return response()->json([
                'success' => false,
                'message' => $sealedUsage->isValidCode((string) $code)
                    ? 'Scellé introuvable.'
                    : 'Scellé introuvable : code non conforme (DR ou campagne inconnue).',
                'data' => null
            ], 400);
        }

        $chargementItem = ChargementItem::where('sealed_id', $sealed->id)->first();

        if ($chargementItem) {
            \Log::warning('Sealed already used in chargement - early detection', [
                'sealed_id' => $sealed->id,
                'sealed_code' => $sealed->code,
                'existing_chargement_item_id' => $chargementItem->id,
                'existing_chargement_id' => $chargementItem->chargement_id,
                'user_id' => auth()->user()->id,
                'timestamp' => now()->toDateTimeString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Scellé déjà utilisé.',
                'data' => $chargementItem
            ], 400);
        }

        if ($data->user->agribusiness_id !== $request->user()->agribusiness_id) {
            \Log::warning('Sealed does not belong to user agribusiness', [
                'sealed_code' => $code,
                'sealed_agribusiness_id' => $data->user->agribusiness_id,
                'user_agribusiness_id' => $request->user()->agribusiness_id,
                'user_id' => auth()->user()->id
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Ce scellé n\'appartient pas à votre périmètre d\'achat.',
                'data' => $data
            ], 400);
        }



        //verify that the authenticated user is a magasinier
        if (auth()->user()->type == 'MAGASINIER') {

            if (request()->get('reference') != null) {

                //check if the total weight of the purchase is greater than the maximum weight of the storage
                $chargement = Chargement::where('reference', '=', request()->get('reference'))->first();

                // Check if chargement status is "Termine"
                if ($chargement && $chargement->status === 'Terminé') {
                    \Log::warning('Attempting to add sealed to terminated chargement', [
                        'sealed_code' => $code,
                        'chargement_reference' => $chargement->reference,
                        'chargement_status' => $chargement->status,
                        'user_id' => auth()->user()->id
                    ]);

                    return response()->json([
                        'success' => false,
                        'message' => 'Ce chargement est déjà terminé. Impossible d\'ajouter des scellés.',
                        'data' => null
                    ], 400);
                }

                //get the speculation of the chargement
                $speculation_chargement = $chargement->speculation_id;
                $speculation_achat = $data->year->speculation_id;

                //check if the speculation of the chargement is the same as the speculation of the purchase
                if ($speculation_chargement != $speculation_achat) {
                    \Log::warning('Sealed speculation mismatch with chargement', [
                        'sealed_code' => $code,
                        'chargement_speculation_id' => $speculation_chargement,
                        'purchase_speculation_id' => $speculation_achat,
                        'chargement_reference' => request()->get('reference'),
                        'user_id' => auth()->user()->id
                    ]);

                    return response()->json([
                        'success' => false,
                        'message' => 'Le scellé n\'appartient pas à la spéculation du chargement.',
                        'data' => $data
                    ], 400);
                }


                //get all the sealeds from redis
                $sealeds = Redis::zrange('chrg:' . request()->get('reference'), 0, -1);

                // Log::info("sealeds: " . json_encode($sealeds));
                $itemsWeight = PurchaseItem::whereIn('code', $sealeds)->sum('weight');

                // Poids du sac = somme de TOUS les achats de ce scellé (demi-sac).
                // Avant le 24/11/2026, seul le premier achat trouvé était retenu :
                // CHRG-79-00017387-23-25 enregistré 435,5 kg trop léger.
                $poidsDuSac = round((float) $lignesDuScelle->poids, 2);

                $itemsWeight += $poidsDuSac;
                //update the if statement to check if the item weight if less than by 10% or greater than by 10% or equal than the quantity pass

                $totalWeight = $chargement->quantity;
                //dd($itemsWeight, $totalWeight);

                if (

                    $itemsWeight <= $totalWeight || // Exactly equal
                    $itemsWeight >= $totalWeight * 0.9 && $itemsWeight <= $totalWeight * 1.1 // Within ±10%
                ) {

                    // Log::info("inside if statement");
                    Redis::zadd('chrg:' . request()->get('reference'), $code, $code);
                    $chargement->status = "Démarré";
                    // Deadlock (40001) le 19/11/2026 sur cet UPDATE, entre ce
                    // scan et deux pauses du même chargement : le scellé était
                    // déjà dans le zset Redis mais pas en base, et le TPE
                    // recevait une 500. Requête autonome : on la rejoue.
                    Interblocage::rejouer(function () use ($chargement) {
                        $chargement->save();
                    });



                    try {
                        $chargementItem = new ChargementItem();
                        $chargementItem->chargement_id = $chargement->id;
                        $chargementItem->storage_id = $chargement->storages->first()->id;
                        $chargementItem->user_id = auth()->user()->id;
                        $chargementItem->weight = $poidsDuSac;
                        $chargementItem->sealed_id = $sealed->id;
                        $chargementItem->save();
                    } catch (\Illuminate\Database\QueryException $e) {
                        // Check if it's a duplicate key error
                        if ($e->getCode() === '23000' || str_contains($e->getMessage(), 'duplicate key')) {
                            \Log::error('Duplicate ChargementItem insertion attempted', [
                                'error_code' => $e->getCode(),
                                'error_message' => $e->getMessage(),
                                'sealed_id' => $sealed->id,
                                'sealed_code' => $sealed->code,
                                'chargement_id' => $chargement->id,
                                'chargement_reference' => $chargement->reference,
                                'user_id' => auth()->user()->id,
                                'user_email' => auth()->user()->email,
                                'agribusiness_id' => auth()->user()->agribusiness_id,
                                'request_data' => $request->all(),
                                'timestamp' => now()->toDateTimeString(),
                                'existing_chargement_item' => ChargementItem::where('sealed_id', $sealed->id)->first(),
                                'stack_trace' => $e->getTraceAsString()
                            ]);

                            // Check again if the item was created by another request
                            $existingItem = ChargementItem::where('sealed_id', $sealed->id)->first();

                            if ($existingItem) {
                                return response()->json([
                                    'success' => false,
                                    'message' => 'Ce scellé a déjà été ajouté au chargement. Il s\'agit probablement d\'une double soumission.',
                                    'error_type' => 'DUPLICATE_SEALED_IN_CHARGEMENT',
                                    'data' => [
                                        'sealed_code' => $sealed->code,
                                        'existing_chargement_item' => $existingItem,
                                        'timestamp' => now()->toDateTimeString()
                                    ]
                                ], 409); // 409 Conflict
                            }
                        }

                        // Re-throw if it's not a duplicate key error or if no existing item found
                        \Log::error('ChargementItem creation failed with unexpected error', [
                            'error_code' => $e->getCode(),
                            'error_message' => $e->getMessage(),
                            'sealed_id' => $sealed->id,
                            'sealed_code' => $sealed->code,
                            'chargement_id' => $chargement->id,
                            'timestamp' => now()->toDateTimeString()
                        ]);

                        throw $e;
                    }
                }
            } else {
                $user_id = auth()->user()->id;
                Redis::zadd('mag:' . $user_id, $code, $code);
            }
        }


        return response()->json([
            'success' => true,
            'message' => 'Purchase detail successfully returned.',
            'data' => $this->formData($data, $code)
        ], 200);
    }


    public function removeByCode(Request $request, $code)
    {
        // Check if the user is a 'MAGASINIER'
        if (auth()->user()->type == 'MAGASINIER') {
            // Check if a 'chargement_id' is provided in the request
            if (request()->get('reference') != null && !is_null($code)) {
                // Remove the code from the 'chrg:<chargement_id>' set
                $sealed = Sealed::whereCode($code)->get()->first();
                if (!is_null($sealed)) {
                    Redis::zrem('chrg:' . request()->get('reference'), $code);
                    //verifier si le scelle existe dans chargement_items
                    $chargement_item = ChargementItem::where('sealed_id', $sealed->id)->first();
                    if (!is_null($chargement_item)) {
                        $chargement_item->delete();
                    }
                    // $verifiedPurchaseItem = VerifiedPurchaseItem::where('code', $code)->get()->first();
                    // if (!is_null($verifiedPurchaseItem)) {
                    //     $verifiedPurchaseItem->delete();
                    // }

                } else {
                    return response()->json([
                        'code' => 400,
                        'message' => "Sealed $code does not exists"
                    ]);
                }
            } else {
                // Get the user's ID
                $user_id = auth()->user()->id;
                // Remove the code from the 'mag:<user_id>' set
                Redis::zrem('mag:' . $user_id, $code);
            }

            return response()->json([
                'code' => 200,
                'message' => "sealed removed"
            ]);
        } else {
            return response()->json([
                'code' => 400,
                'message' => "User is not magasinier"
            ]);
        }
    }

    private function formData($purchase, $code)
    {
        return [
            'id' => $purchase->id,
            'reference' => $purchase->reference,
            'farmer_id' => $purchase->farmer_id,
            'user_id' => $purchase->user_id,
            'amount_push' => $purchase->amount_push,
            'latitude' => $purchase->latitude,
            'longitude' => $purchase->longitude,
            'origin' => $purchase->origin,
            'type' => $purchase->type,
            'user' => $purchase->user,
            'farmer' => $purchase->farmer,
            'year' => $purchase->year->load('speculation'),
            'status' => $purchase->status,
            'certifications' => $purchase->certifications,
            'purchase_items' => [$purchase->purchaseItems->where('code', '=', $code)->first()],
            'created_at' => $purchase->created_at,
            'updated_at' => $purchase->updated_at,
        ];
    }

    /**
     * @param PurchaseVerificationRequest $request
     * @return JsonResponse
     */
    public function storeVerified(PurchaseVerificationRequest $request)
    {
        // Coupée par défaut (12/12/2026) : voir config/chargement.php. Même
        // réponse qu'avant, pour que le mobile ne relance pas l'envoi.
        if (!config('chargement.verification_achats_active')) {
            return response()->json([
                'success' => true,
                'message' => 'verification successfully created.',
                'data' => []
            ], 200);
        }

        app(SealedFormatPolicy::class)->assertItems($request->get('items'), $request->user()->agribusiness);

        $data = $request->all();
        $data['user_id'] = $request->user()->id;
        ProcessPurchaseVerification::dispatch($data)->onQueue('purchases');
        $data = [];
        return response()->json([
            'success' => true,
            'message' => 'verification successfully created.',
            'data' => $data
        ], 200);
    }
}
