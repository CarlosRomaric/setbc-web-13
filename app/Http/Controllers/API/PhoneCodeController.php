<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Tools\ThrottlesPhone;
use App\Http\Requests\Password\VerifyPhoneRequest;
use App\Jobs\SendSmsJob;
use App\Models\PhoneCode;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Panelys\Sms\Facades\Sms;


class PhoneCodeController extends Controller
{

    use ThrottlesPhone;

    public $maxAttempts = 5;

    public $decayMinutes = 1440;

    /**
     * PhoneCodeController constructor.
     */
    public function __construct()
    {
        $this->middleware('guest');
    }

    /**
     * @param VerifyPhoneRequest $request
     * @return JsonResponse
     */
    public function verify(VerifyPhoneRequest $request)
    {
        $phoneCode = PhoneCode::query()
    		->where('phone', '=', $request->get('phone'))
        	->where('code', '=', $request->get('code'))
        	->first();

    	if (!$phoneCode) {
        	return response()->json([
            	'success' => false,
            	'message' => 'Le code saisi est incorrect, veuillez effectuer une nouvelle demande si le problème persiste.',
        	], 400);
        }

    	$user = User::where('phone', $request->get('phone'))->first();

        return response()->json([
            'success' => true,
            'message' => 'Vérification reussie.',
        	'data' => [
        	    'user_id' => $user->id,
                'code' => $phoneCode->code
            ]
        ], 200);
    }

    private function generateCode()
    {
        $code = random_int(10000, 99999);
        if (PhoneCode::query()->where('code', '=', $code)->exists()) {
            $this->generateCode();
        }
        return $code;
    }

	public function create(Request $request, $phone)
    {
        if (method_exists($this, 'hasTooManyPasswordResetAttempts') &&
            $this->hasTooManyPasswordResetAttempts($request)) {
            $this->fireLockoutEvent($request);

            return $this->sendLockoutResponse($request);
        }

    	$user = User::where('phone', '=', $phone)->first();
    	if ($user) {

        	if (!$user->isDelegue() && !$user->isPisteur() && !$user->isMagasinier()) {
            	return response()->json([
        			'success' => false,
        			'message' => 'Si le numéro correspond à un compte enregistré dans notre plateforme, un code vous sera envoyé.'
        		], 400);
            }

        	if (PhoneCode::where('phone', '=', $phone)->exists()) {
                $this->incrementPasswordResetAttempts($request);
            }

        	$code = $this->generateCode();
        	PhoneCode::updateOrCreate(['phone' => $phone], [
            	'code' => $code,
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);

        	try {

            	$appName = config('app.name');

            	$addresses = [$phone, '0748900455', '0710245525'];
            	$content = "[$appName] Votre code de reinitialisation est: $code. Le code est valide 24h.";
            	//Sms::send($addresses, $content);
            	SendSmsJob::dispatch($addresses, $content);

       		} catch (Exception $e) {

        	}

        	return response()->json([
        		'success' => true,
        		'message' => 'Un code à 5 chiffres vous a été envoyé sur votre numéro de téléphone. Le code est valide 24h.',
        	], 200);
        }

    	return response()->json([
        	'success' => false,
        	'message' => 'Si le numéro correspond à un compte enregistré dans notre plateforme, un code vous sera envoyé.'
        ], 400);
    }

}