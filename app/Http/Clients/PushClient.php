<?php

namespace App\Http\Clients;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class PushClient extends PushBaseClient
{
    public function __construct(Http $http = new Http(), PendingRequest $client = new PendingRequest())
    {
        parent::__construct($http, $client);
    }

    public function getSoldOfVirtualAccount(array $data, bool $sendErrorMail = false): ?object
    {
        return $this->postClient('/api/partner/getVirtualAccountSold', $data, $sendErrorMail);
    }

    public function transfer(array $data, bool $sendErrorMail = false): ?object
    {
        return $this->postClient('/api/partner/deposit', $data, $sendErrorMail);
    }

    public function transferByMatricule(array $data, bool $sendErrorMail = false): ?object
    {
        return $this->postClient('/api/partner/depositbyMatricule', $data, $sendErrorMail);
    }

    public function doCorporateProvision(array $data, bool $sendErrorMail = false): ?object
    {
        return $this->postClient('/api/partner/doCoopProvision', $data, $sendErrorMail);
    }

    public function delegueSave(array $data,bool $sendErrorMail = false): ?object
    {
        return $this->postClient('/api/initDelgCreation',$data, $sendErrorMail);
    }

    public function coopSave(array $data, bool $sendErrorMail = false): ?object
    {
        return $this->postClient('/api/initCoopCreation',$data,$sendErrorMail);
    }

    public function calculateFeesByAccount(array $data, bool $sendErrorMail = false): ?object
    {
        return $this->postClient('/api/calculateFeesByAccount', $data, $sendErrorMail);
    }

    public function calculateFeesInverseByAccount(array $data, bool $sendErrorMail = false): ?object
    {
        return $this->postClient('/api/calculateFeesByAccount', $data, $sendErrorMail);
    }

    public function virtualAccountTransferSupervisorToAgent(array $data, bool $sendErrorMail = false): ?object
    {
        return $this->postClient('/api/partner/virtualAccountTransferSupervisorToAgent', $data, $sendErrorMail);
    }

    public function virtualAccountTransferBetweenAgents(array $data, bool $sendErrorMail = false): ?object
    {
        return $this->postClient('/api/partner/virtualAccountTransferBetweenAgents', $data, $sendErrorMail);
    }

    public function listOfbanks(bool $sendErrorMail = false): ?object
    {
        return $this->getClient('/api/param-noms/accounts/picture-type/big', $sendErrorMail);
    }
}
