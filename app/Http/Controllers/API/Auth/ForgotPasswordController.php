<?php

namespace App\Http\Controllers\API\Auth;

use App\Http\Controllers\Tools\ThrottlesPhone;
use App\Http\Requests\Password\ChangePasswordRequest;
use App\Http\Requests\Password\NewPasswordRequest;
use App\Models\PhoneCode;
use App\Utilities\HttpStatus;
use App\Http\Requests\Password\ForgotPasswordRequest;
use App\Models\PasswordReset;
use App\Models\User;
use App\Notifications\Password\PasswordForgotNotification;
use Carbon\Carbon;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Passport\RefreshTokenRepository;

class ForgotPasswordController extends Controller
{

    use ThrottlesPhone;

    public function __construct()
    {
     	$this->middleware('auth:api')->only('change');
    }

    /**
     * Send a reset link to the given user.
     *
     * @param ForgotPasswordRequest $request
     *
     * @return JsonResponse
     */
    public function forgot(ForgotPasswordRequest $request)
    {
        $user = User::where('email', '=', request('email'))->first();

        if ($user == null) {
            return response()->json([
                'success' => false,
                'message' => 'Si vos informations sont correcte vous recevrez un email contenant les instructions pour la réinitialisation de votre mot de passe.'
            ], HttpStatus::HTTP_BAD_REQUEST);
        }

        $passwordReset = PasswordReset::updateOrCreate($request->only('email'), [
            'token' => Str::random(60),
            'created_at' => Carbon::now()
        ]);

        $user->notify(new PasswordForgotNotification($user, $passwordReset));

        return response()->json([
            'success' => true,
            'message' => "Un email a été envoyé à {$request->get('email')}, veuillez suivre les instructions
            pour la réinitialisation de votre mot de passe.",
        ]);
    }

    /**
     * Password Change
     *
     * @param ChangePasswordRequest $request
     * @return JsonResponse
     */
    public function change(ChangePasswordRequest $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Vous ne pouvez pas changer votre mot de passe, veuillez réessayer ou contacter le support.',
            ], HttpStatus::HTTP_BAD_REQUEST);
        }

        if (!Hash::check($request->get('current_password'), $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Vous ne pouvez pas changer votre mot de passe, veuillez vérifier votre mot de passe actuel puis réessayer.',
            ], HttpStatus::HTTP_BAD_REQUEST);
        }

        $update = $user->update([
            'password' => bcrypt($request->get('new_password')),
            'last_password_change_date' => Carbon::now()
        ]);

        if ($update) {
            // Token revocation disabled to allow multiple device sessions
            // $refreshTokenRepository = app(RefreshTokenRepository::class);
            // foreach(User::find($user->id)->tokens as $token) {
            //     $token->revoke();
            //     $refreshTokenRepository->revokeRefreshTokensByAccessTokenId($token->id);
            // }

            return response()->json([
                'success' => true,
                'message' => 'Le mot de passe a bien été changé.'
            ]);
        }

        return response()->json([
                'success' => false,
                'message' => 'Une erreur s\'est produite, veuillez réessayer.',
            ], HttpStatus::HTTP_BAD_REQUEST);
    }

	/**
     * @param NewPasswordRequest $request
     * @return JsonResponse
     */
    public function reset(NewPasswordRequest $request)
    {
        $user = User::where('id', $request->get('id'))->first();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Vous ne pouvez pas changer votre mot de passe, veuillez réessayer ou contacter le support.',
            ], 400);
        }

        $phoneCode = PhoneCode::query()
            ->where('phone', '=', $user->phone)
            ->where('code', '=', $request->get('code'))
            ->first();

        if (!$phoneCode || Carbon::now()->diffInMinutes(Carbon::parse($phoneCode->created_at)) > 1440) {
            return response()->json([
                'success' => false,
                'message' => 'Votre demande de réinitialisation de mot de passe est invalide ou a expirée, veuillez effectuer une nouvelle demande.',
            ], 400);
        }

        $update = $user->update([
            'password' => bcrypt($request->get('password')),
            'last_password_change_date' => Carbon::now()
        ]);

        if ($update) {
            // Token revocation disabled to allow multiple device sessions
            // $refreshTokenRepository = app(RefreshTokenRepository::class);
            // foreach(User::find($user->id)->tokens as $token) {
            //     $token->revoke();
            //     $refreshTokenRepository->revokeRefreshTokensByAccessTokenId($token->id);
            // }

            $this->clearPasswordResetAttempts($request, $phoneCode->phone);
            $phoneCode->delete();

            return response()->json([
                'success' => true,
                'message' => 'Le mot de passe a bien été changé.'
            ], 200);
        }

        return response()->json([
                'success' => false,
                'message' => 'Une erreur s\'est produite, veuillez réessayer.',
            ], 400);
    }
}
