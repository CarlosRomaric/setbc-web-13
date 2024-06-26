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
        $data = PaiementFailed::with('purchase.purchaseItems')->where('user_id', '=', $request->user()->id)
    		->isUnPaid()
    		->orderBy('created_at')
            ->get();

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

        //purchase_type = "mixte" ou "total"
        //amount_push
        //amount_espece;
    	$paiementFailed = PaiementFailed::where('id', '=', $request->get('id'))->first();

    	$amount = $request->amount_push;
    	$posId = $paiementFailed->pos_id;
    	$senderNumber = $paiementFailed->sender;
        $cash = $request->amount_espece;

    	try {
            $farmer = Farmer::where('phone', '=', $paiementFailed->receiver)->first();
        	$data = PanelysPush::transferByMatricule($amount, $posId, $senderNumber, $farmer->identifier,$paiementFailed->reference);

        } catch(Exception $e) {
        	$errorReason = $e->getMessage();
        }

    	if (is_array($data) && $data['success']) {

        	$reference = $data['data']['transactionId'];

        	$purchase = Purchase::with('farmer', 'purchaseItems')->where($paiementFailed->type == 'OFFLINE' ? 'reference_synchro' : 'reference', '=', $paiementFailed->reference)->first();
        	if ($purchase) {

            	Purchase::find($purchase->id)->update(['reference' => $reference, 'status' => 'PAYE','amount_push'=>$amount,'cash_amount'=>$request->amount_espece]);

        		if ($paiementFailed->type == 'OFFLINE') {
            		PurchaseSms::where('reference', '=', $purchase->reference_synchro)->update([
            			'reference_panelys' => $reference,
            			'status' => 'PAYE'
            		]);
            	}
            }

        	PaiementFailed::find($paiementFailed->id)->update(['status' => 'PAYE']);
        	$paiementFailed->delete();

            try {

                $date = Carbon::now()->format('d/m/Y H:i');
                $quantity = $purchase->purchaseItems->reduce(function($total, $item) {
                    return $total + $item->weight;
                }, 0);

                $amount = $purchase->purchaseItems->reduce(function($total, $item) {
                    return $total + $item->amount;
                }, 0);

                $addresses = [$purchase->farmer->phone, '0709851750','0502227585'];
                $content = "Recu d'achat {$purchase->year->speculation->speculation_name}\n Quantite net: $quantity Kg\n Montant net paye: $amount XOF\n Ref: $reference\n Date: $date\n Agent: {$purchase->user->lastname} {$purchase->user->firstname}";
                //Sms::send($addresses, $content);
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

    	$paiementFailed->update(['reason' => (is_array($data) && is_array($data['data'])) ? (array_key_exists('msg', $data['data']) ? $data['data']['msg'] : $errorReason) : $errorReason]);

        return response()->json([
            'success' => false,
            'message' => (is_array($data) && is_array($data['data'])) ? (array_key_exists('msg', $data['data']) ? $data['data']['msg'] : $errorReason) : $errorReason,
    		'data' => (is_array($data) && is_array($data['data'])) ? $data : $errorReason,
        ], 400);
    }

}
