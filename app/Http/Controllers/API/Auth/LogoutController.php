<?php

namespace App\Http\Controllers\API\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Laravel\Passport\RefreshTokenRepository;

class LogoutController extends Controller
{
    /**
     * LogoutController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * Logout default action
     *
     * @param Request $request
     * @return JsonResponse
     //* @throws AuthorizationException
     */
    public function __invoke(Request $request)
    {
        $user = $request->user();
        // Token revocation disabled to allow multiple device sessions
        // $refreshTokenRepository = app(RefreshTokenRepository::class);
        // foreach($user->tokens as $token) {
        //     $token->revoke();
        //     $refreshTokenRepository->revokeRefreshTokensByAccessTokenId($token->id);
        // }

        return response()->json([
            'success' => true,
            'message' => 'User has successfully logged out.'
        ], 200);
    }
}
