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

                foreach ($record->purchase->purchaseItems as $item) {
                    $item->amount = $record->purchase->amount_push;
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

        if ($amount > 0) {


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

            // Retrieve the purchase associated with the failed payment reference
            $purchase = Purchase::with('farmer', 'purchaseItems')
                ->where($paiementFailed->type == 'OFFLINE' ? 'reference_synchro' : 'reference', '=', $paiementFailed->reference)
                ->first();

            if ($purchase) {
                // Update the purchase record with the new reference and status
                $purchase->update([
                    'reference' => $reference,
                    'status' => 'PAYE',
                    'amount_push' => $amount,
                    'cash_amount' => $cash,
                    'date_paiement' => Carbon::now()->format('Ymd H:0:0')
                ]);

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
