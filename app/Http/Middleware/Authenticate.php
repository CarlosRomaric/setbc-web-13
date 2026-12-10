<?php

namespace App\Http\Middleware;

use App\Models\McpClient;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authenticate as Middleware;

class Authenticate extends Middleware
{
    /**
     * Authentifie, puis refuse les jetons MCP sur la garde « api ».
     *
     * Pentest Panelys du 09/12/2026, V6 : un jeton délivré au serveur MCP (scope
     * « mcp », pour Claude) était accepté par toute l'API mobile /api/v1 protégée
     * par auth:api — profil, frais, achats… alors que l'écran de consentement ne
     * promet que la lecture des données par l'assistant. Passport ne contrôle pas
     * le scope de lui-même : c'est ici qu'on cloisonne.
     *
     * /mcp n'est pas concerné : il passe par McpAuthenticate, qui interroge la
     * garde directement, sans ce middleware. Les jetons de l'appli mobile portent
     * « * » et jamais « mcp » écrit en toutes lettres (GuardMcpOAuth le refuse aux
     * clients non MCP), ils passent donc comme avant.
     *
     * ⚠️ On cloisonne sur le CLIENT qui a émis le jeton, pas seulement sur son
     * scope : un jeton MCP renouvelé avec « scope= » vide sort SANS le scope mcp
     * (league/oauth2-server accepte un sous-ensemble vide). Revue appsec du lot 1.
     */
    protected function authenticate($request, array $guards)
    {
        parent::authenticate($request, $guards);

        if (! in_array('api', $guards, true)) {
            return;
        }

        $user = $this->auth->guard('api')->user();
        // passportToken() et non token() : User::token() rend le jeton Push.
        $token = $user !== null && method_exists($user, 'passportToken') ? $user->passportToken() : null;

        if ($token === null) {
            return;
        }

        if (in_array(config('mcp.scope', 'mcp'), (array) $token->scopes, true)
            || McpClient::isCachedMcpClient(isset($token->client_id) ? (string) $token->client_id : null)) {
            throw new AuthenticationException('Unauthenticated.', $guards, $this->redirectTo($request));
        }
    }

    /**
     * Get the path the user should be redirected to when they are not authenticated.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return string|null
     */
    protected function redirectTo($request)
    {
        if (! $request->expectsJson()) {
            return route('backend.auth.showLoginForm');
        }
    }
}
