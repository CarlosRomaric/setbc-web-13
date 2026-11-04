<?php

namespace App\Http\Middleware\Mcp;

use App\Models\McpClient;
use App\Support\McpAccess;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * ============================================================================
 *  QUI APPELLE /mcp — QUATRE CONDITIONS, TOUTES VÉRIFIÉES À CHAQUE APPEL
 * ============================================================================
 *
 * 1. Un jeton OAuth Passport valide (signature, non révoqué, utilisateur existant).
 * 2. Émis pour un CLIENT MCP (table mcp_clients). ⚠️ Indispensable : les jetons
 *    de l'application mobile portent le scope « * », que Passport fait passer
 *    pour n'importe quel scope. Sans ce contrôle, un jeton de délégué volé sur
 *    un terminal ouvrirait la base à Claude.
 * 3. Le scope « mcp » écrit EN TOUTES LETTRES (pas « * »).
 * 4. Pas plus vieux que mcp.access_token_minutes. Passport émet des jetons d'un
 *    an pour toute l'application ; on raccourcit ici, pour /mcp seulement.
 * Puis la permission MCP ACCES — retirée, elle coupe l'accès au prochain appel,
 * sans attendre l'expiration du jeton.
 *
 * Un refus d'authentification (1 à 4) rend 401 avec l'en-tête WWW-Authenticate
 * qui indique au client où se connecter (RFC 9728) ; une permission manquante
 * rend 403. Le journal (McpLogRequests, placé avant) garde trace des deux.
 */
class McpAuthenticate
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::guard('api')->user();
        if ($user === null) {
            return $this->unauthorized('invalid_token', 'Missing or invalid access token');
        }

        $token = $user->passportToken();
        if ($token === null || ! McpClient::isMcpClient($token->client_id)) {
            return $this->unauthorized('invalid_token', 'This token was not issued for the SETBC MCP server');
        }

        $request->attributes->set('mcp_user', $user);
        $request->attributes->set('mcp_token_id', $token->id);
        $request->attributes->set('mcp_client_id', (string) $token->client_id);

        if (! in_array(config('mcp.scope'), (array) $token->scopes, true)) {
            return $this->unauthorized('insufficient_scope', 'The token lacks the mcp scope');
        }

        // Le modèle Token de Passport n'a pas de timestamps : created_at arrive
        // en chaîne brute, d'où le parse.
        $issuedAt = $token->created_at !== null ? Carbon::parse($token->created_at) : null;
        if ($issuedAt === null || $issuedAt->lt(now()->subMinutes(config('mcp.access_token_minutes')))) {
            return $this->unauthorized('invalid_token', 'The access token has expired');
        }

        if (! McpAccess::canConnect($user)) {
            return new JsonResponse([
                'error' => 'forbidden',
                'error_description' => "Ce compte n'a pas la permission " . McpAccess::ACCESS . '.',
            ], 403);
        }

        // Pour throttle:mcp, qui compte par utilisateur.
        $request->setUserResolver(function () use ($user) {
            return $user;
        });

        return $next($request);
    }

    private function unauthorized(string $error, string $description): JsonResponse
    {
        $metadata = config('mcp.base_url') . '/.well-known/oauth-protected-resource/mcp';

        return new JsonResponse(
            ['error' => $error, 'error_description' => $description],
            401,
            ['WWW-Authenticate' => sprintf(
                'Bearer realm="setbc", error="%s", error_description="%s", scope="%s", resource_metadata="%s"',
                $error,
                $description,
                config('mcp.scope'),
                $metadata
            )]
        );
    }
}
