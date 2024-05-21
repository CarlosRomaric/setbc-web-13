<?php

namespace App\Http\Clients;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class BaseClient
{
    private Http $client;

    public function __construct(Http $client)
    {
        $this->client = $client;
    }

    public function withHeaders(array $headers): PendingRequest
    {
        return $this->client::withHeaders($headers);
    }

    public function baseUrl(string $baseUrl): void
    {
        $this->client::baseUrl($baseUrl);
    }
}
