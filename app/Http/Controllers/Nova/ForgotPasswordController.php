<?php

namespace App\Http\Controllers\Nova;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Nova\Http\Controllers\ForgotPasswordController as NovaForgotPasswordController;

/**
 * « Mot de passe oublié » de Nova (/admin/password/email), sans oracle.
 *
 * Pentest Panelys 09/12/2026, V9 : Nova répondait « Aucun utilisateur n'a été
 * trouvé avec cette adresse » pour une adresse inconnue, et un message de succès
 * sinon — de quoi vérifier si une adresse est celle d'un administrateur. La
 * réponse est maintenant la même dans tous les cas (adresse inconnue, envoi
 * réussi, envoi refusé parce que trop rapproché).
 *
 * Routes déclarées dans NovaServiceProvider::routes(), à la place de
 * withPasswordResetRoutes(), avec une limite de débit.
 */
class ForgotPasswordController extends NovaForgotPasswordController
{
    public const MESSAGE = 'Si un compte correspond à cette adresse, un lien de réinitialisation vient de lui être envoyé.';

    /**
     * L'envoi part APRÈS la réponse (revue appsec du lot 2) : sinon la durée
     * de la réponse trahissait encore l'adresse connue (jeton bcrypt + mail
     * envoyé pendant la requête) alors que le texte était identique.
     */
    public function sendResetLinkEmail(Request $request)
    {
        $this->validateEmail($request);

        $credentials = $this->credentials($request);

        // Laravel 9 sérialise la closure, même en exécution après réponse : elle
        // ne doit emporter que des valeurs simples. Le broker (qui tient une
        // connexion PDO) est donc résolu à l'intérieur, comme le fait Nova.
        dispatch(function () use ($credentials) {
            \Illuminate\Support\Facades\Password::broker(config('nova.passwords'))->sendResetLink($credentials);
        })->afterResponse();

        return $this->neutralResponse($request);
    }

    protected function sendResetLinkResponse(Request $request, $response)
    {
        return $this->neutralResponse($request);
    }

    protected function sendResetLinkFailedResponse(Request $request, $response)
    {
        return $this->neutralResponse($request);
    }

    private function neutralResponse(Request $request)
    {
        return $request->wantsJson()
            ? new JsonResponse(['message' => self::MESSAGE], 200)
            : back()->with('status', self::MESSAGE);
    }
}
