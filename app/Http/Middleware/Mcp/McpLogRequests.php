<?php

namespace App\Http\Middleware\Mcp;

use App\Mcp\McpServer;
use App\Services\Mcp\McpLogger;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * ============================================================================
 *  JOURNALISER CHAQUE APPEL /mcp — DEMANDE ET RÉPONSE, REFUS COMPRIS
 * ============================================================================
 *
 * Placé AVANT l'authentification et le débit : un jeton refusé, une permission
 * manquante, un débit dépassé laissent aussi leur ligne.
 *
 * ⚠️ PAS DE RÉPONSE SANS JOURNAL. Si l'écriture du journal échoue, la réponse
 * est remplacée par une erreur : Claude ne reçoit jamais de données dont on ne
 * pourrait pas dire, plus tard, à qui elles ont été rendues. L'écriture se fait
 * donc AVANT d'envoyer la réponse (pas dans terminate(), où un échec passerait
 * inaperçu) — quelques millisecondes de plus par appel.
 */
class McpLogRequests
{
    private McpLogger $logger;

    public function __construct(McpLogger $logger)
    {
        $this->logger = $logger;
    }

    public function handle(Request $request, Closure $next)
    {
        $started = microtime(true);

        $response = $next($request);

        $status = $response->getStatusCode();
        $trace = (array) $request->attributes->get('mcp_trace', []);
        $user = $request->attributes->get('mcp_user');

        try {
            $this->logger->record($request, $this->event($status), [
                'user_id' => $user ? (string) $user->getKey() : null,
                'oauth_client_id' => $request->attributes->get('mcp_client_id'),
                'token_id' => $request->attributes->get('mcp_token_id'),
                'jsonrpc_method' => $trace['method'] ?? null,
                'tool' => $trace['tool'] ?? null,
                'request' => $this->logger->encode($request->getContent()),
                'response' => $this->logger->encode($response->getContent()),
                'http_status' => $status,
                'is_error' => $status >= 400 || ! empty($trace['is_error']),
                'rows' => $trace['rows'] ?? null,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'proposal_id' => $trace['proposal_id'] ?? null,
            ]);
        } catch (Throwable $e) {
            report($e);

            return new JsonResponse(
                ['jsonrpc' => '2.0', 'id' => null, 'error' => [
                    'code' => McpServer::INTERNAL_ERROR,
                    'message' => 'The request could not be logged, so it was not answered. Try again later.',
                ]],
                503
            );
        }

        return $response;
    }

    private function event(int $status): string
    {
        if ($status === 401 || $status === 403) {
            return 'auth.refused';
        }

        return $status === 429 ? 'throttled' : 'rpc';
    }
}
