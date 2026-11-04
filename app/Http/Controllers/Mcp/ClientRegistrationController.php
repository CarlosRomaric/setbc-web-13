<?php

namespace App\Http\Controllers\Mcp;

use App\Http\Controllers\Controller;
use App\Models\McpClient;
use App\Services\Mcp\McpLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;

/**
 * ============================================================================
 *  POST /oauth/register — CLAUDE S'ENREGISTRE COMME CLIENT OAUTH (RFC 7591)
 * ============================================================================
 *
 * Avant de faire connecter un utilisateur, Claude se déclare : son nom et
 * l'adresse où renvoyer l'utilisateur après la connexion. On lui crée un client
 * Passport PUBLIC (sans secret — il ne saurait pas le garder) et on le note dans
 * mcp_clients.
 *
 * ⚠️ L'ENREGISTREMENT EST OUVERT À TOUS, SANS COMPTE : c'est ce que prévoit le
 * protocole. Il ne donne pourtant AUCUN accès — il faut encore qu'un utilisateur
 * SETBC porteur de MCP ACCES se connecte et consente. Ce qui le borne :
 *
 *   - les adresses de retour sont limitées à Claude (claude.ai, claude.com) et
 *     au poste local (Claude Code). Un site tiers ne peut donc pas recevoir le
 *     code d'autorisation d'un utilisateur piégé ;
 *   - débit par IP (routes/mcp.php) et plafond total de clients ;
 *   - chaque enregistrement est journalisé.
 */
class ClientRegistrationController extends Controller
{
    public function store(Request $request, ClientRepository $clients, McpLogger $logger)
    {
        $data = $request->json()->all();
        $redirects = $data['redirect_uris'] ?? null;
        $name = trim((string) ($data['client_name'] ?? 'Client MCP'));
        $authMethod = $data['token_endpoint_auth_method'] ?? 'none';

        $error = $this->metadataError($redirects, $authMethod, $data);
        if ($error === null && McpClient::count() >= config('mcp.max_clients')) {
            $error = 'Too many MCP clients are registered; ask the SETBC team to clean up.';
        }

        if ($error !== null) {
            $body = ['error' => 'invalid_client_metadata', 'error_description' => $error];
            $this->log($logger, $request, null, 400, $body);

            return new JsonResponse($body, 400);
        }

        $name = Str::limit($name !== '' ? $name : 'Client MCP', 150, '');

        $client = DB::transaction(function () use ($clients, $name, $redirects, $request) {
            $client = $clients->create(null, $name, implode(',', $redirects), null, false, false, false);

            McpClient::create([
                'oauth_client_id' => (string) $client->getKey(),
                'client_name' => $name,
                'registered_ip' => $request->ip(),
                'registered_user_agent' => Str::limit((string) $request->userAgent(), 297),
            ]);

            return $client;
        });

        $body = [
            'client_id' => (string) $client->getKey(),
            'client_id_issued_at' => $client->created_at->getTimestamp(),
            'client_name' => $name,
            'redirect_uris' => array_values($redirects),
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
            'scope' => config('mcp.scope'),
        ];
        $this->log($logger, $request, (string) $client->getKey(), 201, $body);

        return new JsonResponse($body, 201);
    }

    private function metadataError($redirects, $authMethod, array $data): ?string
    {
        if (! is_array($redirects) || $redirects === [] || count($redirects) > 5) {
            return 'redirect_uris must list 1 to 5 addresses.';
        }

        foreach ($redirects as $uri) {
            if (! is_string($uri) || ! static::redirectAllowed($uri)) {
                return 'redirect_uri not allowed: ' . (is_string($uri) ? Str::limit($uri, 200) : 'invalid value');
            }
        }

        if ($authMethod !== 'none') {
            return 'Only public clients (token_endpoint_auth_method=none) may register.';
        }

        foreach ((array) ($data['grant_types'] ?? []) as $grant) {
            if (! in_array($grant, ['authorization_code', 'refresh_token'], true)) {
                return "grant_type not allowed: {$grant}";
            }
        }

        return null;
    }

    /**
     * L'adresse correspond-elle à l'un des motifs autorisés ? La virgule est
     * refusée : Passport range toutes les adresses d'un client dans une seule
     * colonne, séparées par des virgules.
     */
    public static function redirectAllowed(string $uri): bool
    {
        if (strpos($uri, ',') !== false || strlen($uri) > 300) {
            return false;
        }

        foreach (config('mcp.redirect_uris') as $pattern) {
            if (strpos($pattern, '*') === false) {
                if ($uri === $pattern) {
                    return true;
                }
                continue;
            }

            // « * » = un numéro de port, rien d'autre.
            $regex = '#^' . str_replace('\*', '[0-9]{1,5}', preg_quote($pattern, '#')) . '$#';
            if (preg_match($regex, $uri)) {
                return true;
            }
        }

        return false;
    }

    private function log(McpLogger $logger, Request $request, ?string $clientId, int $status, array $body): void
    {
        $logger->record($request, 'oauth.register', [
            'oauth_client_id' => $clientId,
            'request' => $logger->encode($request->getContent(), true),
            'response' => $logger->encode($body, true),
            'http_status' => $status,
            'is_error' => $status >= 400,
        ]);
    }
}
