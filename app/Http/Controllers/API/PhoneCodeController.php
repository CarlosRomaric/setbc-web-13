<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Tools\ThrottlesPhone;
use App\Http\Requests\Password\VerifyPhoneRequest;
use App\Jobs\SendSmsJob;
use App\Models\PhoneCode;
use App\Models\User;
use App\Services\Auth\PasswordResetCodeVerifier;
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
    public function verify(VerifyPhoneRequest $request, PasswordResetCodeVerifier $verifier)
    {
        $phoneCode = $verifier->check($request->get('phone'), $request->get('code'));
        $user = $phoneCode ? User::where('phone', $request->get('phone'))->first() : null;

    	if (!$phoneCode || !$user) {
        	return response()->json([
            	'success' => false,
            	'message' => 'Le code saisi est incorrect, veuillez effectuer une nouvelle demande si le problème persiste.',
        	], 400);
        }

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
        // La colonne phone_codes.code est UNIQUE : un code déjà pris ferait échouer
        // l'enregistrement. On tire donc jusqu'à en trouver un de libre.
        do {
            $code = random_int(10000, 99999);
        } while (PhoneCode::query()->where('code', '=', $code)->exists());

        return $code;
    }

	public function create(Request $request, $phone, PasswordResetCodeVerifier $verifier)
    {
        // ⚠️ La base ignore les espaces de fin et certains caractères invisibles :
        // « 0701… » suivi d'un espace retrouve l'agent, alors que le compteur y voit
        // un autre numéro. Sans ce filtre, ajouter un espace redonnait 5 demandes.
        if (! preg_match('/^\+?[0-9]+\z/', (string) $phone)) {
            return $this->neutralResponse();
        }

        if (method_exists($this, 'hasTooManyPasswordResetAttempts') &&
            $this->hasTooManyPasswordResetAttempts($request)) {
            $this->fireLockoutEvent($request);

            return $this->sendLockoutResponse($request);
        }

    	// CHAQUE demande compte, que le numéro existe ou non. Ne compter que les
    	// comptes connus révélerait lesquels existent : eux seuls finiraient bloqués.
    	$this->incrementPasswordResetAttempts($request);

    	$user = User::where('phone', '=', $phone)->first();
    	if ($user && ($user->isDelegue() || $user->isPisteur() || $user->isMagasinier())) {

        	$code = $this->generateCode();
        	PhoneCode::updateOrCreate(['phone' => $phone], [
            	'code' => $code,
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);

        	// Nouveau code, nouveaux essais.
        	$verifier->resetFailures($phone);

        	try {

            	$appName = config('app.name');

            	$addresses = [$phone];
            	$content = "[$appName] Votre code de reinitialisation est: $code. Le code est valide 24h.";
            	//Sms::send($addresses, $content);
            	SendSmsJob::dispatch($addresses, $content);

       		} catch (Exception $e) {

        	}
        }

    	return $this->neutralResponse();
    }

    /**
     * Réponse IDENTIQUE dans tous les cas : sinon cette route publique permet de
     * tester des numéros un à un pour dresser la liste des agents.
     */
    private function neutralResponse(): JsonResponse
    {
    	return response()->json([
        	'success' => true,
        	'message' => 'Si le numéro correspond à un compte enregistré dans notre plateforme, un code vous sera envoyé. Le code est valide 24h.',
        ], 200);
    }

}