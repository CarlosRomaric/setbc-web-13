<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\API\PurchaseVerificationRequest;
use App\Jobs\SendSmsJob;
use App\Models\Farmer;
use App\Models\PaiementFailed;
use App\Models\Purchase;
use App\Models\PurchaseContentious;
use App\Models\PurchaseItem;
use App\Models\PurchaseSms;
use App\Models\Sealed;
use App\Models\VerifiedPurchase;
use App\Models\VerifiedPurchaseItem;
use App\Models\Year;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Panelys\Push\Facades\Push as PanelysPush;
use Illuminate\Support\Facades\Log;
use Panelys\Sms\Facades\Sms;


class PurchaseController extends Controller
{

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
            ->latest('created_at')
            ->with('farmer', 'purchaseItems', 'user', 'year.speculation')
            ->where('user_id', $request->user()->id)
            ->filter($request->only('search'))
            ->fromYear($request->only('year_id'))
            ->take(10)
            ->get();

        return response()->json($data, 200);
    }

	public function sidore()
    {

    	if (!$request->user()->isPartner()) {
        	return response()->json([
            	'success' => false,
            	'message' => "Accès non autorisé."
            ], 403);
        }

    	$json_response = [];

    	foreach(VerifiedPurchaseItem::all() as $data) {

        		$datas = [
                     "producteur_id"=>$data->verifiedPurchase->purchase->farmer->identifier,
                     "cooperative_id"=>$data->verifiedPurchase->purchase->user->agribusiness->reference,
                     "utilisateur_id"=>$data->verifiedPurchase->purchase->user->reference,
                     "speculation"=>$data->verifiedPurchase->purchase->year->speculation->speculation_name,
                     "magasin"=>$data->verifiedPurchase->storage->name,
                     "campagne"=>$data->verifiedPurchase->purchase->year->name,
                     "reference_achat"=>$data->verifiedPurchase->purchase->reference,
                     "code_scelle"=>$data->code,
                     "prix_bord_champs"=>$data->verifiedPurchase->purchase->year->price,
                     "poids"=>$data->purchaseItem->weight,
                     "valeur"=>$data->purchaseItem->amount,
                     "certification"=>$data->verifiedPurchase->purchase->certifications,
                     "latitude"=>$data->verifiedPurchase->purchase->latitude,
                     "longitude"=>$data->verifiedPurchase->purchase->longitude,
                     "date_achat"=>date('d-m-Y H:i:s',strtotime($data->verifiedPurchase->purchase->created_at)),
                     "date_reception"=>date('d-m-Y H:i:s',strtotime($data->created_at)),
                     // "departement"=>$data->verifiedPurchase->purchase->user->agribusiness->departement,
                     // "delegation"=>$data->verifiedPurchase->purchase->user->agribusiness->delegation->delegation_name,
            		];

        	$json_response[] = $datas;
        }

        return response()->json([
            'purchases' => $json_response
        ], 200);
    }

	public function transactionsolder()
    {

    	if (!$request->user()->isPartner()) {
        	return response()->json([
            	'success' => false,
            	'message' => "Accès non autorisé."
            ], 403);
        }

    	$json_response = [];

    	foreach (Purchase::all() as $data) {

        		$amount = $data->purchaseItems->reduce(function ($total, $item) {
                        	return $total + $item->amount;
                    	}, 0);

        		$weight = $data->purchaseItems->reduce(function ($total, $item) {
                        	return $total + $item->weight;
                    	}, 0);

        		$datas = [
                     "producteur_id" => $data->farmer->identifier,
                     "cooperative_id" => $data->user->agribusiness->reference,
                     "utilisateur_id" => $data->user->reference,
                     "reference_achat" => $data->reference,
                     "poids" => $weight,
                     "nombre_sacs" => $data->purchaseItems->count(),
                     "montant" => $amount,
                     "statut" => $data->status=='PAYE' ? 'PAYER' : 'NON PAYER',
                     "latitude" => $data->latitude,
                     "longitude" => $data->longitude,
                     "date_paiement" => date('d-m-Y H:i:s', strtotime($data->created_at)),
            	];

        	$json_response[] = $datas;
        }

        return response()->json([
            "transactions" => $json_response
        ], 200);
    }

	public function transactions()
    {
    	if (!$request->user()->isPartner()) {
        	return response()->json([
            	'success' => false,
            	'message' => "Accès non autorisé."
            ], 403);
        }

    	$json_response = [];

    	foreach (Purchase::all() as $data) {

            $data->verifiedPurchase = $data->verifiedPurchase->first();

            if ($data->verifiedPurchase) {

                $purchase_items = [];

                foreach ($data->purchaseItems as $purchaseItems) {

                    $purchase_items[]= [
                        "reference_setbc" => $data->reference,
                        "code_scelle" => $purchaseItems->code,
                        "poids" => $purchaseItems->weight,
                        "valeur" => $purchaseItems->amount,
                        "code_magasin" => $data->verifiedPurchase->storage->id,
                        "date_reception" => date('d-m-Y H:i:s',strtotime($data->verifiedPurchase->purchase->created_at)),
                        "status" => "livré"
                    ];
                }

                $amount = $data->purchaseItems->reduce(function ($total, $item) {
                            return $total + $item->amount;
                        }, 0);

                $weight = $data->purchaseItems->reduce(function ($total, $item) {
                            return $total + $item->weight;
                        }, 0);

                $datas = [
                    "reference_achat" => $data->reference,
                    "producteur_id" => $data->farmer->identifier,
                    "fournisseur" => $data->user->agribusiness->name,
                    "collecteur" => $data->user->reference,
                    "produit" => $data->year->speculation->speculation_name,
                    "code_campagne" => $data->year->id,
                    "code_traite" => $data->year->type,
                    "volume" => $weight,
                    "nombre_sacs" => $data->purchaseItems->count(),
                    "code_certification" => $data->certifications,
                    "latitude"=>$data->latitude,
                    "longitude"=>$data->longitude,
                    "prix_bord_champs" => $data->year->price,
                    "code_parcelle" => null,
                    "montant" => $amount,
                    "type_achat" => $data->origin,
                    "montant_push" => $data->amount_push,
                    "montant_espece" => $amount-$data->amount_push,
                    "statut" => $data->status=='PAYE' ? 'PAYER' : 'NON PAYER',
                    "date_paiement" => date('d-m-Y H:i:s',strtotime($data->created_at)),
                    "sacs" => $purchase_items
                ];

                $json_response[] = $datas;
            }
        }

        return response()->json([
            "transactions" => $json_response
        ], 200);
    }

    private function code()
    {
        $firstPrefix = random_int(100, 999);
        $secondPrefix = random_int(100, 999);

        return "P-{$firstPrefix}-{$secondPrefix}";
    }

    private function generateRef()
    {
        $code = $this->code();
        if (Purchase::query()->where('reference', '=', $code)->exists()) {
            $this->generateRef();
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

    /**
     * @param Request $request
     * @return JsonResponse
     * @throws Exception
     */
    public function store(Request $request)
    {
        $errorReason = null;
        $result = null;

        $reference = $this->generateRef();

        $user = $request->user();
        $year = Year::where('id', '=', $request->get('year_id'))->first();
    	$farmer = Farmer::where('id', '=', $request->get('farmer_id'))->first();

    	if (Purchase::where('reference_synchro', '=', $request->get('id'))->exists()) {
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

        $purchase = Purchase::firstOrCreate(['reference_synchro' => $request->get('id')], [
            'reference' => $reference,
            'farmer_id' => $request->get('farmer_id'),
            'user_id' => $user->id,
            'amount_push' => $amountPush,
            'latitude' => $request->get('latitude'),
            'longitude' => $request->get('longitude'),
            'origin' => 'ONLINE',
            'type' => $request->get('type'),
        	'year_id' => $year->id,
        	'certifications' => $request->get('certifications')
        ]);

        $quantity = 0;
        $amount = 0;

        foreach (json_decode($request->get('weights')) as $item) {
            $purchaseItem = PurchaseItem::create([
                'purchase_id' => $purchase->id,
                'code' => $item->code,
                'weight' => number_format((float) ($item->weight), 2, '.', ''),
                'amount' => $year->price * ($item->weight)
            ]);

        	$this->createSealed($user, $item->code, $purchaseItem);

            $quantity += $item->weight;
            $amount += $year->price * ($item->weight);
        }

    	$posId = $user->agribusiness->pos_id;
    	$senderNumber = $user->username_panelys;

    	try {
        	$result = PanelysPush::transferByMatricule($amountPush, $posId, $senderNumber, $farmer->identifier);
        } catch(Exception $e) {
        	$errorReason = $e->getMessage();
        }

    	if (is_array($result) && $result['success']) {

        	$reference = $result['data']['transactionId'];
       		Purchase::find($purchase->id)->update(['reference' => $reference, 'status' => 'PAYE']);

        	$date = Carbon::now()->format('d/m/Y H:i');

        	try {

            	//$addresses = [$farmer->phone, '0748900455', '0709851750'];
                if(env('APP_ENV')=='qa')
                {
                    $addresses = ['0748900455', '0709851750','0502227585'];

                }else{
                    $addresses = [$farmer->phone, '0748900455', '0709851750','0502227585'];
                }
            	$content = "Recu d'achat {$year->speculation->speculation_name}\n Quantite net: $quantity Kg\n Montant net paye: $amount XOF\n Ref: $reference\n Date: $date\n Agent: {$user->lastname} {$user->firstname}";
            	//Sms::send($addresses, $content);
            	SendSmsJob::dispatch($addresses, $content);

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

        	$paiementFailed = PaiementFailed::updateOrCreate(['reference' => $reference], [
            	'pos_id' => $posId,
            	'sender' => $senderNumber,
            	'receiver' => $farmer->phone,
            	'amount' => $amountPush,
            	'type' => 'ONLINE',
            	'reference' => $reference,
            	'reason' => (is_array($result) && is_array($result['data']) && array_key_exists('msg', $result['data'])) ? $result['data']['msg'] : json_encode($errorReason),
            	'user_id' => $user->id
            ]);

        	Purchase::find($purchase->id)->update(['status' => 'IMPAYE']);

        	$this->sendPurchasePaymentFailedSms($quantity, $amountPush, $farmer, $user, $year);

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
                'message' => 'Echec de paiement, la pesée a bien été enregistrée. Veuillez réessayer le paiement dans le menu <<Paiement en attente.>>',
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
            $addresses = [$agent->phone, $farmer->phone, '0748900455', '0709851750'];

            $content = "Le paiement de $amount XOF ($quantity Kg de {$year->speculation->speculation_name}) du producteur {$farmer->lastname} {$farmer->firstname} (Matricule: {$farmer->identifier}) a echoue. Veuillez reessayer ou contacter le support.";
            //Sms::send($addresses, $content);
        	SendSmsJob::dispatch($addresses, $content);

        } catch (Exception $e) {
			Log::error($e->getMessage());
        }
    }

	private function createSealed($user, $code, $purchaseItem)
    {
    	$sealed = Sealed::where('code', $code)->where('statut', 'USED')->first();
        if ($sealed) {
           $purchaseContentious = PurchaseContentious::create([
               'code' => $code,
               'comment' => 'DOUBLON DE SCELLE',
               'user_id' => $user->id
           ]);
         } else {
           Sealed::where('code', $code)->update([
              'statut' => 'USED',
              'purchase_item_id' => $purchaseItem->id
           ]);
         }
    }

    /**
     * @param Request $request
     * @return JsonResponse
     * @throws Exception
     */
    public function storeFromSms(Request $request)
    {
        $reference = $this->generateRef();

        $user = $request->user();
    	$farmer = Farmer::where('id', '=', $request->get('farmer_id'))->first();
        $year = Year::where('id', '=', $request->get('year_id'))->first();

    	if (Purchase::where('reference_synchro', '=', $request->get('id'))->exists()) {
        	return response()->json([
                'success' => true,
                'message' => 'Le paiement de la pesée a bien été effectué.',
                'meta' => []
            ], 200);
        }

    	$amountPush = (int) $request->get('amount_push');

    	if (is_float($amountPush)) {
        	return response()->json([
                'success' => false,
                'message' => 'Le format du montant est incorrect.',
                'meta' => []
            ], 400);
        }

    	$purchaseSms = PurchaseSms::where('reference', '=', $request->get('id'))->first();

        $purchase = Purchase::firstOrCreate(['reference_synchro' => $request->get('id')], [
            'reference' => (!is_null($purchaseSms) && $purchaseSms->reference_panelys) ? $purchaseSms->reference_panelys : $reference,
            'farmer_id' => $request->get('farmer_id'),
            'user_id' => $user->id,
            'amount_push' => $amountPush,
            'latitude' => $request->get('latitude'),
            'longitude' => $request->get('longitude'),
            'origin' => 'OFFLINE',
        	'type' => $request->get('type'),
        	'year_id' => $year->id,
        	'certifications' => $request->get('certifications')
        ]);

        $quantity = 0;
        $amount = 0;

        foreach ($request->get('weights') as $item) {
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

    	$posId = $user->agribusiness->pos_id;
    	$senderNumber = $user->username_panelys;

        $this->createOrUpdatePaymentInfo($request, $posId, $senderNumber, $quantity, $amount, $purchase, $user, $farmer, $year, 'OFFLINE');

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

    private function createOrUpdatePaymentInfo($request, $posId, $senderNumber, $quantity, $amount, $purchase, $user, $farmer, $year, $type)
    {
    	$errorReason = null;
        $result = null;
    	$reference = $request->get('id');
        $amountPush = (int) $request->get('amount_push');

    	$purchaseSms = PurchaseSms::where('reference', '=', $reference)->first();
    	if ($purchaseSms) {
        	PurchaseSms::where('reference', '=', $reference)->update(['purchase_id' => $purchase->id]);
        	if ($purchaseSms->reference_panelys && $purchaseSms->status == 'PAYE') {
            	Purchase::find($purchase->id)->update([
                	'status' => 'PAYE'
                ]);
            }
        } else {
        	try {
        		$result = PanelysPush::transferByMatricule($amountPush, $posId, $senderNumber, $farmer->identifier);
        	} catch(Exception $e) {
        		$errorReason = $e->getMessage();
        	}

    		if (is_array($result) && $result['success']) {
        		$reference = $result['data']['transactionId'];
       			Purchase::find($purchase->id)->update(['reference' => $reference, 'status' => 'PAYE']);

            	$paiementFailed = PaiementFailed::where('reference', '=', $reference)->first();
            	if ($paiementFailed) {
                	PaiementFailed::find($paiementFailed->id)->update(['status' => 'PAYE']);
                	$paiementFailed->delete();
                }

        		$date = Carbon::now()->format('d/m/Y H:i');

        		try {
            		$addresses = [$farmer->phone, '0748900455', '0709851750'];
            		$content = "Recu d'achat {$year->speculation->speculation_name}\n Quantite net: $quantity Kg\n Montant net paye: $amount XOF\n Ref: $reference\n Date: $date\n Agent: {$user->lastname} {$user->firstname}";
                	//Sms::send($addresses, $content);
                	SendSmsJob::dispatch($addresses, $content);
        		} catch (Exception $e) {
					Log::error($e->getMessage());
        		}
        	} else {

            	PaiementFailed::updateOrCreate(['reference' => $reference], [
            		'pos_id' => $posId,
            		'sender' => $senderNumber,
            		'receiver' => $farmer->phone,
            		'amount' => $amountPush,
            		'type' => $type,
            		'reference' => $reference,
            		'reason' => is_array($result) && is_array($result['data']) && array_key_exists('msg', $result['data']) ? $result['data']['msg'] : json_encode($errorReason),
            		'user_id' => $user->id
            	]);

            	PurchaseSms::create([
            		'reference' => $reference,
            		'purchase_id' => $purchase->id,
            		'status' => 'EN ATTENTE'
        		]);

        		Purchase::find($purchase->id)->update(['status' => 'IMPAYE']);

        		$this->sendPurchasePaymentFailedSms($quantity, $amountPush, $farmer, $user, $year);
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
     */
    public function findByCode(Request $request, $code)
    {
        $data = Purchase::with(['user', 'farmer', 'purchaseItems'])
        ->whereHas('purchaseItems', function (Builder $q) use ($code) {
            $q->where('code', '=', $code);
        })->first();

        if (is_null($data) || empty($data)) {
            return response()->json([
                'success' => false,
                'message' => 'Ce scellé n\'est pas recommandé.',
                'data' => $data
            ], 400);
        }

        $verifiedPurchase = VerifiedPurchase::with('purchase', 'storage', 'user', 'items')
            ->whereHas('items', function (Builder $builder) use ($code) {
                $builder->where('code', '=', $code);
            })
            ->first();

        if (!is_null($verifiedPurchase) && !empty($verifiedPurchase)) {
            return response()->json([
                'success' => false,
                'message' => 'Scellé déjà utilisé.',
                'data' => $verifiedPurchase
            ], 400);
        }

        if ($data->user->agribusiness_id !== $request->user()->agribusiness_id) {
            return response()->json([
                'success' => false,
                'message' => 'Ce scellé n\'appartient pas à votre périmètre d\'achat.',
                'data' => $data
            ], 400);
        }

        return response()->json([
            'success' => true,
            'message' => 'Purchase detail successfully returned.',
            'data' => $this->formData($data, $code)
        ], 200);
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
        $verifiedPurchase = null;
        $data = collect();

        foreach ($request->get('items') as $item) {

            $item = (object) $item;

            $verifiedPurchase = VerifiedPurchase::query()
                ->firstOrCreate(['purchase_id' => $item->purchase_id], [
                    'reference' => $this->purchaseReceiptReference(),
                    'storage_id' => $item->storage_id,
                    'purchase_id' => $item->purchase_id,
                    'user_id' => $request->user()->id,
                    'latitude' => $item->latitude,
                    'longitude' => $item->longitude,
                ]);

            VerifiedPurchaseItem::updateOrCreate(['verified_purchase_id' => $verifiedPurchase->id, 'code' => $item->code], [
                'status' => $item->status,
                'purchase_item_id' => PurchaseItem::query()
                    ->where('purchase_id', '=', $item->purchase_id)
                    ->where('code', '=', $item->code)
                    ->first()
                    ->id
            ]);

        	$verifiedPurchaseReceipt = VerifiedPurchase::with(['items' => function($query) use($item) {
                $query->where('code', $item->code);
            }, 'purchase.farmer', 'purchase.purchaseItems', 'purchase.user', 'purchase.year.speculation', 'user', 'storage'])
                ->where('id', '=', $verifiedPurchase->id)
                ->whereHas('items', function ($query) use($item) {
                    $query->where('code', $item->code);
                })
                ->first();

            $data->push($verifiedPurchaseReceipt);
        }

        return response()->json([
            'success' => true,
            'message' => 'verification successfully created.',
            'data' => $data
        ], 200);
    }

}
