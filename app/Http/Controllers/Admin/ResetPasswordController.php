<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Password\ResetPasswordRequest;
use App\Models\PasswordReset;
use App\Models\User;
use App\Notifications\Password\PasswordResetNotification;
use App\Services\Auth\UserAccessRevoker;
use Illuminate\Http\Request;

class ResetPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset requests
    | and uses a simple trait to include this behavior. You're free to
    | explore this trait and override any methods you wish to tweak.
    |
    */

    public function passwordReset(Request $request)
    {
        // « string » : un jeton envoyé en tableau (token[]=…) faisait planter la vue.
        $this->validate($request, [
            'token' => 'required|string'
        ]);

        $passwordReset = PasswordReset::where("token", request('token'))->first();
        if ($passwordReset != null) {
            if ($passwordReset->isExpired()) {
                return view('backend.password.link-expired');
            }
            $messages = [];
        } else {
            // Lien inconnu ou déjà utilisé : la vue affiche ce message À LA PLACE
            // du formulaire, pour ne pas faire saisir un mot de passe pour rien.
            $messages = [
                'message' => 'Le lien a expiré, veuillez effectuer une nouvelle demande.',
                'type' => 'alert-danger'
            ];
        }
        return view('backend.password.password-reset', compact('passwordReset', 'messages'));
    }



    public function changePassword(ResetPasswordRequest $request, UserAccessRevoker $revoker)
    {
        $passwordReset = PasswordReset::where("token", request('token'))->firstOrFail();
        if ($passwordReset->isExpired()) {
            return back()->with([
                'message' => 'Le lien a expiré, veuillez effectuer une nouvelle demande
                à partir de votre application mobile.',
                'type' => 'alert-danger'
            ]);
        }

        $user = User::where('email', $passwordReset->email)->firstOrFail();
        $user->update(['password' => bcrypt(request('password'))]);

        // Si le compte avait été volé, le voleur ne doit pas rester connecté.
        $revoker->revokeAll($user);

        PasswordReset::where('email', $user->email)->delete();

        $user->notify(new PasswordResetNotification($user));

        return back()->with([
            'message' => 'Votre mot de passe a été réinitialisé avec succès.',
            'type' => 'alert-primary',
            'changed' => 'true'
        ]);
    }
}
