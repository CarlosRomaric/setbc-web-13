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
 * ⚠️ Ne pas appeler quand l'utilisateur CONNECTÉ change lui-même son mot de passe :
 * l'application mobile laisse volontairement ses autres appareils connectés.
 */
class UserAccessRevoker
{
    public function revokeAll(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->setRememberToken(Str::random(60));
            $user->save();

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
