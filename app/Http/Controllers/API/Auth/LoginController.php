<?php

namespace App\Http\Controllers\API\Auth;

use App\Http\Controllers\Tools\CredentialsTrait;
use App\Http\Controllers\Tools\ThrottlesLogins;
use App\Http\Requests\API\Auth\LoginRequest;
use Carbon\Carbon;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\Controller;
use Laravel\Passport\RefreshTokenRepository;

class LoginController extends Controller
{
    use CredentialsTrait, ThrottlesLogins;

    /**
     * Échecs tolérés par identifiant et par minute. Était à 500 : relevé pendant
     * la revue du pentest Panelys (N5), la limite ne protégeait de rien.
     */
    public $maxAttempts = 10;

    /**
     * 10 échecs par identifiant en 15 minutes (revue appsec du lot 2) : à 1
     * minute, l'API mobile devenait la voie la plus rapide pour deviner le mot
     * de passe d'un compte web. Le blocage reste temporaire.
     */
    public $decayMinutes = 15;

    /**
     * Login default action
     *
     * @param LoginRequest $request
     * @return mixed
     */
    public function __invoke(LoginRequest $request)
    {

        if (method_exists($this, 'hasTooManyLoginAttempts') &&
            $this->hasTooManyLoginAttempts($request)) {
            $this->fireLockoutEvent($request);

            return $this->sendLockoutResponse($request);
        }
        $exept = ["panelys","ccc"];
        
        $version_app = $request->header('version-app');
        $version_app = str_replace("QA","",$version_app);
        $version_app = str_replace("PROD","",$version_app);
        $version_app = str_replace("V ","",$version_app);
        $version_app = explode(".",$version_app);
        $major_version = isset($version_app[0])?$version_app[0]:0;
        $middle_version = isset($version_app[1])?$version_app[1]:0;
        $minor_version = isset($version_app[2])?$version_app[2]:0;

        if(!in_array($request->login,$exept))
        {
            if ($major_version < 1 || ($major_version == 1 && $middle_version < 17)) // Check for both major and middle version
            {
                return response()->json([
                    'success' => false,
                    'message' => "Échec de connexion avec une ancienne version. Veuillez télécharger la nouvelle version 1.17.0."
                ], 401);
            }
        }


        if (!$this->attemptLogin($request)) {
            return $this->unauthenticated($request);
        }

        return $this->userToken($request);
    }

    /**
     * Set User Token
     *
     * @param Request $request
     * @return mixed
     */
    protected function userToken(Request $request)
    {
        $user = $request->user();

        if ((!$user->isDelegue() && !$user->isPisteur() && !$user->isMagasinier() && !$user->isPartner()) || !$user->isActive()) {
            return $this->accessDenied();
        }

        // La coopérative est-elle désactivée ?
        //
        // Le site refusait déjà ces utilisateurs (DisabledAgribusinessRule),
        // mais PAS l'application mobile, qui ne passe pas par LoginGuard : un
        // délégué d'une coopérative fermée continuait donc d'enregistrer des
        // achats sur le terrain. C'est là que se joue l'activité de campagne,
        // donc c'est là que l'omission coûtait le plus cher.
        //
        // Le test « non null » n'est pas une précaution de style : les comptes
        // d'intégration (panelys, ccc) n'ont AUCUNE coopérative, et les exclure
        // par erreur couperait les échanges avec Push et le référentiel du
        // Conseil.
        if ($user->agribusiness !== null && (int) $user->agribusiness->status === 0) {
            return $this->accessDenied();
        }

        $refreshTokenRepository = app(RefreshTokenRepository::class);

        // foreach($user->tokens as $token) {
        //     $token->revoke();
        //     $refreshTokenRepository->revokeRefreshTokensByAccessTokenId($token->id);
        // }

        $tokenResult = $this->createUserToken($user);

        $token = $tokenResult->token;

        $this->rememberUser($token);

        if ($token->save()) {
            return $this->sendLoginResponse($tokenResult, $user, $request);
        }
        return $this->resourceNotFound();
    }

    /**
     * Send Login Response
     *
     * @param $tokenResult
     * @param $user
     * @param $request
     * @return JsonResponse
     */
    protected function sendLoginResponse($tokenResult, $user, $request)
    {
        $this->clearLoginAttempts($request);

        return response()->json([
            'success' => [
                'token_type' => 'Bearer',
                'expires_at' =>
                    Carbon::parse($tokenResult->token->expires_at)->addYear()
                      ->toDateTimeString(),
                'token' => $tokenResult->accessToken,
                'data' => User::with('agribusiness', 'buyer', 'roles', 'storages')
                    ->where('id', $user->id)
                    ->first()
            ],
        ]);
    }

    /**
     * Create user token
     *
     * @param User $user
     * @return mixed
     */
    protected function createUserToken(User $user)
    {
        return $user->createToken('Personal access token', ['*']);
    }

    /**
     * Set Remember
     *
     * @param $token
     */
    protected function rememberUser($token)
    {
        $token->expires_at = now()->addMonths(12);
    }

    /**
     * Attempt to log the user into the application.
     *
     * @param Request $request
     * @return bool|JsonResponse
     */
    protected function attemptLogin(Request $request)
    {
        return Auth::attempt(
            array_merge(
                $this->credentials($request)
            ),
            true
        );
    }

    /**
     * Unauthenticated
     * @param Request $request
     * @return JsonResponse
     */
    public function unauthenticated($request): JsonResponse
    {
        // If the login attempt was unsuccessful we will increment the number of attempts
        // to login and redirect the user back to the login form. Of course, when this
        // user surpasses their maximum number of attempts they will get locked out.
        $this->incrementLoginAttempts($request);
        // Compté aussi par adresse IP (middleware login.ip, pentest V3).
        // request() et non $request : $request est le LoginRequest, une COPIE
        // de la requête, dont les attributs ne remontent pas au middleware.
        request()->attributes->set('login_failed', true);

        // Pentest V15 : plus de nombre d'essais restants dans le message.
        return response()->json([
            'success' => false,
            'message' => "Echec de connexion, veuillez vérifier vos informations puis réessayer."
        ], 401);
    }

    /**
     * resourceNotFound
     *
     * @return JsonResponse
     */
    public function resourceNotFound(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'L\'opération ne s\'est pas bien passée, veuillez réessayer.'
        ], 400);
    }

    /**
     * resourceNotFound
     *
     * @return JsonResponse
     */
    public function accessDenied(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Accès non autorisé.'
        ], 403);
    }
}