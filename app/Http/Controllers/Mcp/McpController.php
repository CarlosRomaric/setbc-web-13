<?php

namespace App\Http\Controllers\Mcp;

use App\Http\Controllers\Controller;
use App\Mcp\McpServer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * ============================================================================
 *  POST /mcp — LE POINT D'ENTRÉE DE CLAUDE
 * ============================================================================
 *
 * Transport « Streamable HTTP » du protocole MCP, en mode sans état et réponses
 * JSON : un POST = un message JSON-RPC = une réponse JSON. Pas de GET (flux SSE
 * serveur → client) ni de DELETE (fin de session) : on n'ouvre pas de session.
 *
 * Arrivé ici, l'appel a déjà passé, dans l'ordre (routes/mcp.php) :
 *   1. McpLogRequests — qui journalisera la demande et la réponse, quoi qu'il arrive ;
 *   2. McpAuthenticate — jeton OAuth valide, client MCP, scope mcp, permission MCP ACCES ;
 *   3. throttle:mcp — débit par utilisateur.
 */
class McpController extends Controller
{
    public function handle(Request $request, McpServer $server)
    {
        // Un navigateur qui appelle /mcp avec le jeton de quelqu'un (attaque par
        // rebinding DNS, page piégée) envoie un en-tête Origin ; un client MCP non.
        $origin = $request->headers->get('Origin');
        if ($origin !== null && ! in_array($origin, config('mcp.allowed_origins'), true)) {
            return $this->failure($request, $server, 403, McpServer::INVALID_REQUEST, 'Origin not allowed');
        }

        $version = $request->headers->get('MCP-Protocol-Version');
        if ($version !== null && ! in_array($version, config('mcp.protocol_versions'), true)) {
            return $this->failure($request, $server, 400, McpServer::INVALID_REQUEST, "Unsupported MCP-Protocol-Version: {$version}");
        }

        $body = $request->getContent();
        if (strlen($body) > config('mcp.max_request_bytes')) {
            return $this->failure($request, $server, 413, McpServer::INVALID_REQUEST, 'Request too large');
        }

        $message = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return $this->failure($request, $server, 400, McpServer::PARSE_ERROR, 'Parse error');
        }

        // Les lots JSON-RPC (un tableau de messages) ont été retirés du protocole
        // MCP en 2025-06-18 ; les accepter compliquerait le journal pour rien.
        if (is_array($message) && array_is_list($message) && $message !== []) {
            return $this->failure($request, $server, 400, McpServer::INVALID_REQUEST, 'Batch requests are not supported');
        }

        $trace = [];
        $response = $server->handle($request->attributes->get('mcp_user'), $message, $trace);
        $request->attributes->set('mcp_trace', $trace);

        if ($response === null) {
            return new Response('', 202);
        }

        return new JsonResponse($response, 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** GET et DELETE : pas de flux SSE ni de session dans ce serveur. */
    public function methodNotAllowed()
    {
        return new Response('', 405, ['Allow' => 'POST']);
    }

    private function failure(Request $request, McpServer $server, int $status, int $code, string $message): JsonResponse
    {
        $request->attributes->set('mcp_trace', ['is_error' => true]);

        return new JsonResponse($server->error(null, $code, $message), $status);
    }
}
