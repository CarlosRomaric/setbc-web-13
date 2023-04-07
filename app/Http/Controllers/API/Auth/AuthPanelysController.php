<?php

namespace App\Http\Controllers\API\Auth;

use App\Http\Controllers\Tools\CredentialsTrait;
use App\Http\Requests\API\Auth\LoginRequest;
use Carbon\Carbon;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\Controller;
use Laravel\Passport\RefreshTokenRepository;

class AuthPanelysController extends Controller
{
    use CredentialsTrait;

    /**
     * Login default action
     *
     * @param LoginRequest $request
     * @return mixed
     */
    public function __invoke(LoginRequest $request)
    {
        if (!$this->attemptLogin($request)) {
            return $this->unauthenticated();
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

        if ($user->type != 'PANELYS') {
            return $this->accessDenied();
        }

        $refreshTokenRepository = app(RefreshTokenRepository::class);
        foreach($user->tokens as $token) {
            $token->revoke();
            $refreshTokenRepository->revokeRefreshTokensByAccessTokenId($token->id);
        }

        $tokenResult = $this->createUserToken($user);

        $token = $tokenResult->token;

        $this->rememberUser($token);

        if ($token->save()) {
            return $this->sendLoginResponse($tokenResult, $user);
        }
        return $this->resourceNotFound();
    }

    protected function sendLoginResponse($tokenResult, $user)
    {
        return response()->json([
            'success' => [
                'token_type' => 'Bearer',
                'expires_at' =>
                    Carbon::parse($tokenResult->token->expires_at)
                      ->toDateTimeString(),
                'token' => $tokenResult->accessToken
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
     *
     * @return JsonResponse
     */
    public function unauthenticated(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Bad Credentials'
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
            'message' => 'Something is wrong'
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
            'message' => 'User not authorised'
        ], 403);
    }


}
