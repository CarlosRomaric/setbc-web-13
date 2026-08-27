<?php

namespace App\Services;

use App\Constants\RedisConstant;
use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Client HTTP pour l'API Panelys « dépôt producteur + transfert mobile money »
 * (partner-api-gateway). Toutes les méthodes retournent une enveloppe normalisée :
 *
 * [
 *   'network_error'     => bool,        // true si aucune réponse n'a été reçue (résultat inconnu)
 *   'http_status'       => int,
 *   'success'           => bool,        // "status" Panelys : true seulement si dépôt SUCCESS et payout INITIATED
 *   'code'              => string|null, // code Panelys (00, 91151, 10001, ...)
 *   'message'           => string|null,
 *   'partner_reference' => string|null,
 *   'deposit'           => array|null,  // volet dépôt : status/code/message/transactionReference/amount
 *   'payout'            => array|null,  // volet payout : + retryable
 *   'payout_status'     => string|null, // endpoint check-status : PENDING|SUCCESS|FAILED
 *   'retryable'         => bool|null,   // endpoint check-status
 *   'object'            => array,       // l'objet Panelys tel quel (endpoints hors dépôt/payout)
 *   'raw'               => array|null,
 * ]
 */
class PanelysPushClient
{
    const TOKEN_CACHE_KEY = 'panelys-push:partner-access-token';

    public function depositWithMomoPayout(array $payload): array
    {
        return $this->send('post', '/api/partner/depositWithMomoPayout', $payload);
    }

    public function retryPayout(array $payload): array
    {
        return $this->send('post', '/api/partner/momo-payout/retry', $payload);
    }

    public function checkPayoutStatus(string $payoutTransactionReference): array
    {
        return $this->send('get', "/api/partner/momo-payout/check-status/{$payoutTransactionReference}");
    }

    /**
     * L'état du paiement producteur et la disponibilité des opérateurs Mobile Money.
     *
     * Endpoint de RÉCONCILIATION : ces changements nous arrivent normalement par le
     * webhook `producer_payout.availability_changed`, mais Push l'envoie sans
     * attendre d'accusé de réception. Un message peut donc se perdre sans que
     * personne ne s'en aperçoive — c'est ici qu'on se resynchronise.
     */
    public function producerPayoutStatus(): array
    {
        return $this->send('get', '/api/partner/producer-payout-status');
    }

    private function send(string $method, string $uri, array $payload = []): array
    {
        try {
            $response = $this->request($method, $uri, $payload);

            if ($response->status() === 401) {
                $response = $this->request($method, $uri, $payload, true);
            }

            Log::info("PanelysPushClient::{$uri} | payload ".json_encode($payload)." | status {$response->status()} | body ".$response->body());

            return $this->normalize($response->json(), $response->status());
        } catch (ConnectionException $connectException) {
            $message = "PanelysPushClient::{$uri} | payload ".json_encode($payload)." : ".$connectException->getMessage();
            Log::error($message);

            return $this->networkFailure($connectException->getMessage());
        } catch (Exception $exception) {
            $message = "PanelysPushClient::{$uri} | payload ".json_encode($payload)." : ".$exception->getMessage();
            Log::error($message);

            return $this->networkFailure($exception->getMessage());
        }
    }

    private function request(string $method, string $uri, array $payload = [], bool $forceTokenRefresh = false): Response
    {
        $client = $this->client($this->accessToken($forceTokenRefresh));

        return $method === 'get'
            ? $client->get($uri)
            : $client->post($uri, $payload);
    }

    private function client(?string $accessToken = null): PendingRequest
    {
        $client = Http::baseUrl(config('panelys-push.host'))
            ->timeout((int) config('panelys-push.timeout', 30))
            ->withOptions(['connect_timeout' => (int) config('panelys-push.connect_timeout', 10)])
            ->acceptJson();

        return $accessToken ? $client->withToken($accessToken) : $client;
    }

    private function accessToken(bool $forceRefresh = false): ?string
    {
        if ($forceRefresh) {
            Cache::forget(self::TOKEN_CACHE_KEY);
        }

        $accessToken = Cache::get(self::TOKEN_CACHE_KEY);

        if ($accessToken !== null) {
            return $accessToken;
        }

        $response = $this->client()->post('/api/users/signin', [
            'username' => config('panelys-push.username'),
            'password' => config('panelys-push.password'),
        ]);

        $body = $response->json();
        $accessToken = is_array($body) ? ($body['access_token'] ?? null) : null;

        if (!$accessToken) {
            Log::error("PanelysPushClient::signin | status {$response->status()} : authentification Panelys impossible");

            return null;
        }

        $ttl = max((int) ($body['expires_in'] ?? 0) - RedisConstant::BEARER_TOKEN_MALUS, 60);
        Cache::put(self::TOKEN_CACHE_KEY, $accessToken, $ttl);

        return $accessToken;
    }

    private function normalize(?array $body, int $httpStatus): array
    {
        $object = is_array($body) ? ($body['object'] ?? null) : null;
        $object = is_array($object) ? $object : [];

        return [
            'network_error' => false,
            'http_status' => $httpStatus,
            'success' => (bool) ($body['status'] ?? false),
            'code' => isset($body['code']) ? (string) $body['code'] : null,
            'message' => $body['response'] ?? ($object['message'] ?? null),
            'partner_reference' => $object['partnerReference'] ?? null,
            'deposit' => $object['deposit'] ?? null,
            'payout' => $object['payout'] ?? null,
            'payout_status' => $object['status'] ?? null,
            'retryable' => array_key_exists('retryable', $object) ? (bool) $object['retryable'] : null,
            // L'objet Panelys tel quel. Les clés ci-dessus ne couvrent que le flux
            // « dépôt + payout » ; tout autre endpoint (statut du paiement producteur,
            // par exemple) se lirait sinon uniquement dans « raw », ce qui obligerait
            // chaque appelant à connaître la forme de l'enveloppe.
            'object' => $object,
            'raw' => $body,
        ];
    }

    private function networkFailure(string $message): array
    {
        return [
            'network_error' => true,
            'http_status' => 0,
            'success' => false,
            'code' => null,
            'message' => $message,
            'partner_reference' => null,
            'deposit' => null,
            'payout' => null,
            'payout_status' => null,
            'retryable' => null,
            'object' => [],
            'raw' => null,
        ];
    }
}
