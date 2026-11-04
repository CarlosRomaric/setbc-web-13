<?php

namespace App\Http\Controllers\Mcp;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * ============================================================================
 *  LES MÉTADONNÉES OAUTH LUES PAR CLAUDE AVANT DE SE CONNECTER
 * ============================================================================
 *
 * Quand /mcp répond 401, son en-tête WWW-Authenticate renvoie ici. Claude y lit :
 *   1. /.well-known/oauth-protected-resource (RFC 9728) — « cette ressource est
 *      protégée par tel serveur d'autorisation, avec tel scope » ;
 *   2. /.well-known/oauth-authorization-server (RFC 8414) — où s'enregistrer,
 *      où envoyer l'utilisateur, où échanger le code contre un jeton.
 *
 * Le serveur d'autorisation est Passport, déjà en place (/oauth/authorize,
 * /oauth/token). Seul l'enregistrement de client (/oauth/register) est à nous.
 */
class OAuthMetadataController extends Controller
{
    public function protectedResource()
    {
        $base = config('mcp.base_url');

        return new JsonResponse([
            'resource' => $base . '/mcp',
            'authorization_servers' => [$base],
            'scopes_supported' => [config('mcp.scope')],
            'bearer_methods_supported' => ['header'],
            'resource_name' => config('mcp.server_title'),
        ]);
    }

    public function authorizationServer()
    {
        $base = config('mcp.base_url');

        return new JsonResponse([
            'issuer' => $base,
            'authorization_endpoint' => $base . '/oauth/authorize',
            'token_endpoint' => $base . '/oauth/token',
            'registration_endpoint' => $base . '/oauth/register',
            'scopes_supported' => [config('mcp.scope')],
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
        ]);
    }
}
