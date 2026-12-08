<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Jobs\SendOfflineSoldJob;
use App\Jobs\SendSmsJob;
use App\Models\Farmer;
use App\Services\Farmer\PurchaseFarmerResolver;
use App\Models\Purchase;
use App\Models\PaiementFailed;
use App\Models\PurchaseSms;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Panelys\Push\Facades\Push as PanelysPush;
use Illuminate\Support\Facades\Log;
use App\Models\Speculation;
use App\Models\Year;
use App\Models\Depotvente;
use Illuminate\Support\Facades\Redis;

class PurchaseSmsController extends Controller
{

    /**
     * PurchaseSmsController constructor.
     */
    public function __construct()
    {
        // $this->middleware('auth:api');
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request)
    {
        $result = null;
    	$errorReason = null;

		return response()->json([
			'success' => false,
			'message' => 'Purchase sms failed.'
		], 400);

    	$data = $request->all()['sms']['body'];

		if($data['reference']!="DVT")
		{
			$user = User::where('id', '=', $data['ID_Del_pist'])->first();
			$amount = (int) $data['Mt_a_payer'];
			$quantity = (int)$data['Qte_achete'];
			$posId = $user->agribusiness->pos_id;
			$senderNumber = $user->username_panelys;

	
			$farmer = PurchaseFarmerResolver::resolve(Farmer::where('phone', '=', $data['Contact_prod'])->first());//get the farmer
			
			$purchaseSms = PurchaseSms::where('reference', '=', $data['reference'])->first();//get purchase sms object
			
			if ($purchaseSms && $purchaseSms->status == 'PAYE' && !is_null($purchaseSms->reference_panelys)) {
				   return response()->json([
					'success' => false,
					'message' => 'The purchase has already been paid.'
				], 400);
			}
	
			$speculation = Speculation::where('speculation_name',$data['year_id'])->first(); //send specualation_name instead of year_id from mobile
			$year = Year::where('speculation_id',$speculation->id)->where('state','1')->first();
	
			$purchaseSms = PurchaseSms::firstOrCreate(['reference' => $data['reference']], [
				'purchase_id' => null,
				'status' => 'EN ATTENTE',
				'amount_push' => $amount,
				'quantity' => $quantity,
				'user_id' => $user->id,
				'year_id' => $year->id,
			]);
	
			$reference = $data['reference'];

			if($amount > 0 )
			{
				try {
					$result = PanelysPush::transferByMatricule($amount, $posId, $senderNumber, $farmer->identifier,$data['reference']);
				} catch(Exception $e) {
					$errorReason = $e->getMessage();
					Log::debug($errorReason);
				}
			}else{
				$result = ['success' => true, 'data' => ['transactionId' => $data['reference']]];
			}
	

	
			if (is_array($result) && $result['success']) {
	
				$reference = $result['data']['transactionId'];
	
				$purchaseSms = PurchaseSms::with('year.speculation')->where('reference', '=', $data['reference'])->first();
				PurchaseSms::find($purchaseSms->id)->update([
					'reference_panelys' => $reference,
					'status' => 'PAYE'
				]);
	
				Purchase::updateOrCreate(
					[
						'reference' => $purchaseSms->reference_panelys, 
						'reference_synchro' => $purchaseSms->reference
					],
					[
						'reference' => $reference, 
						'status' => 'PAYE',
						'origin' => 'OFFLINE',
						'amount_push'=>$amount,
						'farmer_id'=>$farmer->id,
						'user_id'=>$user->id,
						'year_id'=>$year->id
					]
				);
	
				$this->sendPurchaseReceiptSms($farmer->phone, $amount, $quantity, $reference, $user, $purchaseSms);
	
				return response()->json([
					'success' => true,
					'message' => 'Purchase sms has been successfully completed.',
					'data' => $result['data']
				], 200);
			}else{
				$purchase = Purchase::updateOrCreate(
					[
						'reference' => $purchaseSms->reference_panelys, 
						'reference_synchro' => $purchaseSms->reference
					],
					[
						'reference' => $reference, 
						'status' => 'IMPAYE',
						'origin' => 'OFFLINE',
						'amount_push'=>$amount,
						'farmer_id'=>$farmer->id,
						'user_id'=>$user->id,
						'year_id'=>$year->id
					]
				);
	
				$failed_payment = new PaiementFailed();
				$failed_payment->pos_id=$purchase->user->agribusiness->pos_id;
				$failed_payment->sender=$purchase->user->username_panelys;
				$failed_payment->receiver=$purchase->farmer->phone;
				$failed_payment->amount=$amount;
				$failed_payment->type="OFFLINE";
				$failed_payment->reference = $purchase->reference;
				$failed_payment->reason="";
				if (\App\Services\Push\DepositOutcomeResolver::estInconnu($result)) {
					// Push n'a pas repondu : ligne en verification, aucune relance avant confirmation.
					$failed_payment->marquerEnVerification();
				}
				$failed_payment->user_id=$purchase->user_id;
				$failed_payment->status = "IMPAYE";
				$failed_payment->save();
			}
	
			// Pas de SMS « a echoue » tant que le sort est inconnu : le producteur a peut-etre ete paye.
			if (! \App\Services\Push\DepositOutcomeResolver::estInconnu($result)) {
				$this->sendPurchasePaymentFailedSms($quantity, $amount, $farmer, $user->phone, $purchaseSms,$result);
			}
	
			return response()->json([
				'success' => false,
				'message' => 'Purchase sms failed.'
			], 400);

		}else{

            $reference = $this->generateRef($request);

			$user = User::find($request->input('sms.body.year_id'));
			$farmer = PurchaseFarmerResolver::resolve(Farmer::where('phone', '=', $request->input('sms.body.Mt_a_payer'))->first());
			$speculation = Speculation::where('speculation_name',$request->input('sms.body.date'))->first(); //send specualation_name instead of year_id from mobile
			$year = Year::where('speculation_id',$speculation->id)->where('state','1')->first();
			if (Purchase::where('reference_synchro', '=', $request->get('id'))->exists()) {
				return response()->json([
					'success' => true,
					'message' => 'Le paiement de la pesée a bien été effectué.',
					'meta' => []
				], 200);
			}
			$quantity = $request->input('sms.body.ID_Del_pist');

			$amountPush = $request->input('sms.body.Qte_achete');
			$redisKey = $reference . ':amount';
			Redis::set($redisKey,$amountPush);

			$redisKey = $reference. ':quantity';
			Redis::set($redisKey,$quantity);
	
			$purchase = Purchase::firstOrCreate(['reference_synchro' => $request->input('sms.body.Contact_prod')], [
				'reference' => $reference,
				'farmer_id' => $farmer->id,
				'user_id' => $user->id,
				'amount_push' => 0,
				'latitude' => 0,
				'longitude' => 0,
				'origin' => 'OFFLINE',
				'type' => null,
				'year_id' => $year->id,
				'certifications' => null,
				'setbc_reference'=>$reference
			]);
	
			$quantity = 0;
			$amount = 0;
	

	
			$depotvente = Depotvente::create([
				'agribusiness_id'=> $user->agribusiness->id,
				'farmer_id'=>$farmer->id,
				'purchase_id'=>$purchase->id,
				'due_date'=>Carbon::now()->addDays(30),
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

    }

	private function sendPurchaseReceiptSms($farmerPhoneNumber, $amount, $quantity, $reference, $user, $purchaseSms)
    {
    	try {

        	$date = Carbon::now()->format('d/m/Y H:i:s');

            $addresses = [$farmerPhoneNumber];

            $content = "Recu d'achat {$purchaseSms->year->speculation->speculation_name}\n Quantite net: $quantity Kg\n Montant net paye: $amount XOF\n Ref: $reference\n Date: $date\n Agent: {$user->lastname} {$user->firstname}";
            //Sms::send($addresses, $content);
        	SendSmsJob::dispatch($addresses, $content);

        	//Send offline sold to delegate tpe phone number
            SendOfflineSoldJob::dispatch($user);

        } catch (Exception $e) {
			Log::error($e->getMessage());
        }
    }

	private function sendPurchasePaymentFailedSms($quantity, $amount, $farmer, $agentNumber, $purchaseSms,$result)
    {
    	try {
            $addresses = [$agentNumber, $farmer->phone];

			$result = (is_array($result) && is_array($result['data']) && array_key_exists('msg', $result['data'])) ? $result['data']['msg'] : null;
            $content = "Le paiement de $amount XOF ($quantity Kg de {$purchaseSms->year->speculation->speculation_name}) du producteur {$farmer->lastname} {$farmer->firstname} (Matricule: {$farmer->identifier}) a echoue. Veuillez reessayer ou contacter le support. $result";
            //Sms::send($addresses, $content);
        	SendSmsJob::dispatch($addresses, $content);

        } catch (Exception $e) {
			Log::error($e->getMessage());
        }
    }

	private function generateRef()
    {
        $code = $this->code();    
        if (Purchase::query()->where('reference', '=', $code)
            ->orWhere('setbc_reference', '=', $code)
            ->exists()) {
            return $this->generateRef(); // Recursive call if the code exists
        }
    
        return $code;
    }

	private function code()
    {
        $firstPrefix = random_int(100, 999);
        $secondPrefix = random_int(100, 999);

        return "DV-{$firstPrefix}-{$secondPrefix}";
    }

}
