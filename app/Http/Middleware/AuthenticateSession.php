<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Session\Middleware\AuthenticateSession as BaseAuthenticateSession;

/**
 * Coupe une session web dès que le mot de passe du compte a changé.
 *
 * Le middleware de Laravel retient dans la session l'empreinte du mot de passe,
 * puis la compare à chaque page. Les sessions déjà ouvertes au déploiement n'ont
 * pas d'empreinte : elles en reçoivent une et ne sont pas déconnectées.
 *
 * ⚠️ Pourquoi cette classe : sans adresse, Laravel renvoie vers la route nommée
 * « login ». Ici, ce nom désigne le POST de l'API mobile, inutilisable depuis un
 * navigateur. On indique donc la vraie page de connexion du back-office.
 */
class AuthenticateSession extends BaseAuthenticateSession
{
    /** Clé de session : le compte auquel appartient l'empreinte retenue. */
    private const OWNER_KEY = 'password_hash_owner';

    /**
     * ⚠️ auth()->logout() n'efface pas l'empreinte de la session. Sans ce contrôle,
     * quand A se déconnecte et que B se connecte dans le même navigateur, B serait
     * comparé à l'empreinte de A et expulsé aussitôt.
     */
    public function handle($request, Closure $next)
    {
        if ($request->hasSession() && $request->user()) {
            $session = $request->session();
            $userId = (string) $request->user()->getAuthIdentifier();

            if ($session->has(self::OWNER_KEY) && $session->get(self::OWNER_KEY) !== $userId) {
                $session->forget('password_hash_' . $this->auth->getDefaultDriver());
            }

            $session->put(self::OWNER_KEY, $userId);
        }

        return parent::handle($request, $next);
    }

    protected function logout($request)
    {
        $this->guard()->logoutCurrentDevice();

        $request->session()->flush();

        throw new AuthenticationException(
            'Unauthenticated.',
            [$this->auth->getDefaultDriver()],
            route('backend.auth.showLoginForm')
        );
    }
}
