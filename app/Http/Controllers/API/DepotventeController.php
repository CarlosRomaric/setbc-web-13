<?php

namespace App\Http\Controllers\API;

use App\Services\Sealed\SealedFormatPolicy;
use App\Http\Controllers\Controller;
use App\Services\Push\PushPaymentSwitch;
use Illuminate\Http\Request;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Farmer;
use App\Services\Farmer\PurchaseFarmerResolver;
use App\Models\Year;
use App\Models\Speculation;

use App\Models\Depotvente;
use App\Services\Sealed\SealedUsage;
use Carbon\Carbon;
use PaneFlys\Sms\Facades\Sms;
use App\Jobs\SendSmsJob;
use Exception;

class DepotventeController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $depotventes = Depotvente::where('agribusiness_id', $user->agribusiness->id)->get();
        return response()->json($depotventes);
    }

    public function limite(Request $request)
    {
        $user = auth()->user();
        $agribusiness = $user->agribusiness;

        // Calculer directement en base de données sans charger les objets en mémoire
        $utilise = Depotvente::where('depotventes.agribusiness_id', $agribusiness->id)
            ->where('depotventes.status', 0)
            ->join('purchases', 'depotventes.purchase_id', '=', 'purchases.id')
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->sum('purchase_items.weight');

        // Paiements Push coupés (portail développeur) : plus aucun dépôt-vente
        // possible, le reste affiché tombe à zéro. La création elle-même est
        // refusée par le middleware push.payments.dv.
        $pushPaymentsEnabled = PushPaymentSwitch::isEnabled();

        return response()->json([
            'depotVentesUtilise' => $utilise,
            'depotVentesRestant' => $pushPaymentsEnabled ? 40000 - $utilise : 0,
            'pushPaymentsEnabled' => $pushPaymentsEnabled,
            'message' => $pushPaymentsEnabled ? null : PushPaymentSwitch::MESSAGE,
        ]);
    }

    public function storeFromSms(Request $request)
    {
        app(SealedFormatPolicy::class)->assertItems($request->get('weights'), $request->user()->agribusiness);


        $reference = $this->generateRef();

        $user = $request->user();
        $farmer = PurchaseFarmerResolver::resolve(Farmer::where('id', '=', $request->get('farmer_id'))->first());

        $speculation = Speculation::where('speculation_name', $request->get('year_id'))->first(); //send specualation_name instead of year_id from mobile
        $year = Year::where('speculation_id', $speculation->id)->where('state', '1')->first();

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

        $purchase = Purchase::firstOrCreate(['reference_synchro' => $request->get('id')], [
            'reference' => $reference,
            'farmer_id' => optional($farmer)->id ?? $request->get('farmer_id'),
            'user_id' => $user->id,
            'amount_push' => $amountPush,
            'latitude' => $request->get('latitude'),
            'longitude' => $request->get('longitude'),
            'origin' => 'OFFLINE',
            'type' => $request->get('type'),
            'year_id' => $year->id,
            'certifications' => $request->get('certifications'),
            'setbc_reference' => $reference
        ]);

        $quantity = 0;
        $amount = 0;

        foreach ($request->get('weights') as $item) {
            // Check if the code already exists in this purchase
            $existingItem = PurchaseItem::where('purchase_id', $purchase->id)
                ->where('code', $item['code'])
                ->first();

            if ($existingItem) {
                // Skip this item if it already exists in the purchase
                continue;
            }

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

        $depotvente = Depotvente::create([
            'agribusiness_id' => $user->agribusiness->id,
            'farmer_id' => $farmer->id,
            'purchase_id' => $purchase->id,
            'due_date' => Carbon::now()->addMonth()->format('Y-m-d')
        ]);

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


    public function store(Request $request)
    {
        app(SealedFormatPolicy::class)->assertItems($request->get('weights'), $request->user()->agribusiness);

        $errorReason = null;
        $result = null;

        $reference = $this->generateRef();

        $user = $request->user();
        $speculation_name = $request->get('speculation_name');
        if (is_null(($request->get('speculaltion_name')))) {
            $speculation_name = 'Cacao';
        }

        $speculation = Speculation::where('speculation_name', $speculation_name)->first(); //send specualation_name instead of year_id from mobile
        $year = Year::where('speculation_id', $speculation->id)->where('state', '1')->first();
        $farmer = PurchaseFarmerResolver::resolve(
            Farmer::where('id', '=', $request->get('farmer_id'))->orWhere('identifier', '=', $request->get('farmer_id'))->first()
        );

        // if (Purchase::where('reference_synchro', '=', $request->get('id'))->exists()) {
        // 	return response()->json([
        //         'success' => false,
        //         'message' => 'Le paiement de la pesée a bien été effectué.',
        //         'meta' => []
        //     ], 400);
        // }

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
            'farmer_id' => $farmer->id,
            'user_id' => $user->id,
            'amount_push' => 0, //value should be 0 because it is a depot vente
            'latitude' => $request->get('latitude'),
            'longitude' => $request->get('longitude'),
            'origin' => 'ONLINE',
            'type' => $request->get('type'),
            'year_id' => $year->id,
            'certifications' => $request->get('certifications'),
            'setbc_reference' => $reference
        ]);
        $quantity = 0;
        $amount = 0;
        foreach (json_decode($request->get('weights')) as $item) {
            // Check if the code already exists in this purchase
            $existingItem = PurchaseItem::where('purchase_id', $purchase->id)
                ->where('code', $item->code)
                ->first();

            if ($existingItem) {
                // Skip this item if it already exists in the purchase
                continue;
            }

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


        $depotvente = Depotvente::create([
            'agribusiness_id' => $user->agribusiness->id,
            'farmer_id' => $farmer->id,
            'purchase_id' => $purchase->id,
            'due_date' => Carbon::now()->addMonth()->format('Y-m-d')
        ]);

        try {

            //$addresses = [$farmer->phone, '0748900455', '0709851750'];
            if (env('APP_ENV') == 'qa') {
                $addresses = ['0710245525'];

            } else {
                $addresses = [$farmer->phone];
            }
            $date = Carbon::now()->format('d/m/Y H:i');

            $content = "Recu de depot vente {$year->speculation->speculation_name}\n Quantite net: $quantity Kg\n Montant depot vente: $amount XOF\n Ref: $reference\n Date: $date\n Agent: {$user->lastname} {$user->firstname}";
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
    }


    private function createSealed($user, $code, $purchaseItem)
    {
        app(SealedUsage::class)->markUsed($user, (string) $code, optional($purchaseItem)->id);
    }

    private function code()
    {
        $firstPrefix = random_int(100, 999);
        $secondPrefix = random_int(100, 999);

        return "DV-{$firstPrefix}-{$secondPrefix}";
    }


    private function generateRef()
    {
        $code = $this->code();

        // Check if the code exists in either the 'reference' or 'setbc_reference' column
        if (
            Purchase::query()->where('reference', '=', $code)
                ->orWhere('setbc_reference', '=', $code)
                ->exists()
        ) {
            return $this->generateRef(); // Recursive call if the code exists
        }

        return $code;
    }
}
