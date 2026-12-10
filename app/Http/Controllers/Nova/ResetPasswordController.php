<?php

namespace App\Http\Controllers\Nova;

use App\Services\Auth\PasswordPolicy;
use App\Services\Auth\UserAccessRevoker;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Laravel\Nova\Nova;
use Laravel\Nova\Http\Controllers\ResetPasswordController as NovaResetPasswordController;

/**
 * Réinitialisation Nova (/admin/password/reset), sans second oracle.
 *
 * Pentest V9 : avec un jeton inventé, Nova répondait « aucun utilisateur trouvé »
 * pour une adresse inconnue et « jeton invalide » pour une adresse connue. Les
 * deux cas renvoient désormais le message du jeton invalide.
 */
class ResetPasswordController extends NovaResetPasswordController
{
    /**
     * Revue appsec du lot 2 : la table users est commune au web et à Nova. Sans
     * ceci, /admin/password/reset laissait choisir « password1 » à n'importe
     * quel compte, puis s'en servir sur /login.
     */
    protected function rules()
    {
        $rules = parent::rules();
        $rules['password'] = ['required', 'confirmed', function ($attribute, $value, $fail) {
            if (! app(PasswordPolicy::class)->isValid(is_string($value) ? $value : null)) {
                $fail(PasswordPolicy::MESSAGE);
            }
        }];

        return $rules;
    }

    /**
     * Change le mot de passe SANS ouvrir de session (revue appsec) : Nova
     * connectait l'utilisateur sans passer par LoginGuard (rôle interdit sur
     * le web, coopérative désactivée…). Il se connecte ensuite normalement.
     * Tous ses accès existants tombent : jetons API, MCP et « se souvenir de
     * moi » (il n'est pas connecté, revokeAll est donc le bon appel).
     */
    protected function resetPassword($user, $password)
    {
        $this->setUserPassword($user, $password);
        $user->save();

        app(UserAccessRevoker::class)->revokeAll($user);

        event(new PasswordReset($user));
    }

    protected function sendResetResponse(Request $request, $response)
    {
        if ($request->wantsJson()) {
            return parent::sendResetResponse($request, $response);
        }

        return redirect(Nova::path() . '/login')->with('status', trans($response));
    }

    protected function sendResetFailedResponse(Request $request, $response)
    {
        if ($response === Password::INVALID_USER) {
            $response = Password::INVALID_TOKEN;
        }

        return parent::sendResetFailedResponse($request, $response);
    }
}
