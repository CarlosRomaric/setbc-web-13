<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ============================================================================
 *  COUPER TOUS LES ACCÈS D'UN COMPTE
 * ============================================================================
 *
 * À appeler quand un mot de passe vient d'être RÉINITIALISÉ (mot de passe oublié).
 * Si le compte avait été volé, le voleur ne doit pas rester connecté.
 *
 * Trois portes restent ouvertes après un simple changement de mot de passe :
 *
 *   1. les jetons de l'API (application mobile, connexions Claude) ;
 *   2. les jetons de renouvellement, qui fabriquent de nouveaux jetons d'accès ;
 *   3. le cookie « se souvenir de moi ».
 *
 * La session web, elle, est coupée par le middleware AuthenticateSession.
 *
 * ⚠️ Ne pas appeler revokeAll() quand l'utilisateur CONNECTÉ change lui-même son
 * mot de passe : il couperait aussi le « se souvenir de moi » du navigateur
 * utilisé. Depuis le web, on appelle revokeApiTokens() (voir plus bas).
 * L'application mobile, elle, laisse volontairement ses autres appareils connectés
 * quand on y change son mot de passe.
 */
class UserAccessRevoker
{
    public function revokeAll(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->setRememberToken(Str::random(60));
            $user->save();

            $this->revokeApiTokens($user);
        });
    }

    /**
     * Coupe seulement les jetons de l'API (portes 1 et 2), sans toucher au cookie
     * « se souvenir de moi ».
     *
     * À appeler quand l'utilisateur change lui-même son mot de passe DEPUIS LE WEB
     * (Profil, écran « Changer le mot de passe », écran « Accès ») : un jeton
     * mobile volé ne redemande jamais le mot de passe, il doit donc tomber avec
     * l'ancien. Le navigateur utilisé, lui, reste connecté.
     *
     * ⚠️ Cela déconnecte aussi l'application mobile du titulaire et ses
     * connexions Claude : il devra s'y reconnecter avec le nouveau mot de passe.
     */
    public function revokeApiTokens(User $user): void
    {
        DB::transaction(function () use ($user) {
            // Une sous-requête plutôt qu'une liste d'identifiants : SQL Server
            // refuse plus de 2100 paramètres, et un compte ancien a beaucoup de jetons.
            $accessTokenIds = DB::table('oauth_access_tokens')
                ->where('user_id', $user->getKey())
                ->select('id');

            DB::table('oauth_refresh_tokens')
                ->whereIn('access_token_id', $accessTokenIds)
                ->update(['revoked' => true]);

            DB::table('oauth_access_tokens')
                ->where('user_id', $user->getKey())
                ->update(['revoked' => true, 'updated_at' => now()]);
        });
    }
}
