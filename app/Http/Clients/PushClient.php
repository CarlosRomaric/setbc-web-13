<?php

namespace App\Http\Clients;

use Exception;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PushClient extends PushBaseClient
{
    public function __construct(Http $http = new Http(), PendingRequest $client = new PendingRequest())
    {
        parent::__construct($http, $client);
    }

    public function getSoldOfVirtualAccount(array $data): ?object
    {
        try {
            $response = $this->client->post('/api/partner/getVirtualAccountSold', $data);
            if ($response->object()?->error != null) {
                throw new Exception($response->object()?->error);
            }
            return $response->object();
        }catch (Exception $exception) {
            $message = "PushClient::getSoldOfVirtualAccount | payload ".json_encode($data)." : ".$exception->getMessage();
            Log::error($message);
            $this->sendMail($message);
            return null;
        }
    }
}
