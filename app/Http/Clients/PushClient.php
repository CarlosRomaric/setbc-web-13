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

    /**
     * @throws Exception
     */
    private function checkError(object $response): void
    {
        if (empty($response)) {
            throw new Exception("response is null");
        }
        if ($response->object && is_array($response->object) && array_key_exists('error', $response->object) != null && $response->object['error'] != null) {
            throw new Exception($response->object['error']);
        }

        if (property_exists($response, 'status') && !$response->status) {
            throw new Exception($response->response);
        }
    }

    public function getSoldOfVirtualAccount(array $data, bool $sendErrorMail = false): ?object
    {
        $object = null;

        try {
            $response = $this->client->post('/api/partner/getVirtualAccountSold', $data);
            $object = $response->object();
            $this->checkError($object);
        }catch (Exception $exception) {
            $message = "PushClient::getSoldOfVirtualAccount | payload ".json_encode($data)." : ".$exception->getMessage();
            Log::error($message);
            $this->sendMail($message, $sendErrorMail);
        }

        return $object;
    }

    public function transfer(array $data, bool $sendErrorMail = false): ?object
    {
        $object = null;

        try {
            $response = $this->client->post('/api/partner/deposit', $data);
            $object = $response->object();
            $this->checkError($object);
        }catch (Exception $exception) {
            $message = "PushClient::deposit | payload ".json_encode($data)." : ".$exception->getMessage();
            Log::error($message);
            $this->sendMail($message, $sendErrorMail);
        }

        return $object;
    }

    public function transferByMatricule(array $data, bool $sendErrorMail = false): ?object
    {
        $object = null;

        try {
            $response = $this->client->post('/api/partner/depositbyMatricule', $data);
            $object = $response->object();
            $this->checkError($object);
        }catch (Exception $exception) {
            $message = "PushClient::transferByMatricule | payload ".json_encode($data)." : ".$exception->getMessage();
            Log::error($message);
            $this->sendMail($message, $sendErrorMail);
        }

        return $object;
    }

    public function doCorporateProvision(array $data, bool $sendErrorMail = false): ?object
    {
        $object = null;

        try {
            $response = $this->client->post('/api/partner/doCoopProvision', $data);
            $object = $response->object();
            $this->checkError($object);
        }catch (Exception $exception) {
            $message = "PushClient::doCorporateProvision | payload ".json_encode($data)." : ".$exception->getMessage();
            Log::error($message);
            $this->sendMail($message, $sendErrorMail);
        }

        return $object;
    }

    public function calculateFeesByAccount(array $data, bool $sendErrorMail = false): ?object
    {
        $object = null;

        try {
            $response = $this->client->post('/api/partner/calculateFeesByAccount', $data);
            $object = $response->object();
            $this->checkError($object);
        }catch (Exception $exception) {
            $message = "PushClient::doCorporateProvision | payload ".json_encode($data)." : ".$exception->getMessage();
            Log::error($message);
            $this->sendMail($message, $sendErrorMail);
        }

        return $object;
    }

    public function calculateFeesInverseByAccount(array $data, bool $sendErrorMail = false): ?object
    {
        $object = null;

        try {
            $response = $this->client->post('/api/partner/calculateFeesByAccount', $data);
            $object = $response->object();
            $this->checkError($object);
        }catch (Exception $exception) {
            $message = "PushClient::calculateFeesInverseByAccount | payload ".json_encode($data)." : ".$exception->getMessage();
            Log::error($message);
            $this->sendMail($message, $sendErrorMail);
        }

        return $object;
    }

    public function virtualAccountTransferSupervisorToAgent(array $data, bool $sendErrorMail = false): ?object
    {
        $object = null;

        try {
            $response = $this->client->post('/api/partner/virtualAccountTransferSupervisorToAgent', $data);
            $object = $response->object();
            $this->checkError($object);
        }catch (Exception $exception) {
            $message = "PushClient::virtualAccountTransferSupervisorToAgent | payload ".json_encode($data)." : ".$exception->getMessage();
            Log::error($message);
            $this->sendMail($message, $sendErrorMail);
        }

        return $object;
    }

    public function virtualAccountTransferBetweenAgents(array $data, bool $sendErrorMail = false): ?object
    {
        $object = null;

        try {
            $response = $this->client->post('/api/partner/virtualAccountTransferBetweenAgents', $data);
            $object = $response->object();
            $this->checkError($object);
        }catch (Exception $exception) {
            $message = "PushClient::virtualAccountTransferBetweenAgents | payload ".json_encode($data)." : ".$exception->getMessage();
            Log::error($message);
            $this->sendMail($message, $sendErrorMail);
        }

        return $object;
    }
}
