<?php

namespace App\Traits;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Redis;

trait RedisTrait
{

    private function setEncryptDataInRedisWithExpirationDate(string $dataKey, string $dataValue, int $expirationDate = -1): void
    {
        Redis::setex($dataKey, $expirationDate, Crypt::encrypt($dataValue));
    }

    private function getEncryptDataInRedis(string $dataKey): object | array | string | null
    {
        $redisData = Redis::get($dataKey);

        if ($redisData != null) {
            return Crypt::decrypt($redisData);
        }

        return null;
    }

    private function storeEncryptDataInRedisIfDoesNotExist(string $dataKey, string $dataValue, int $expirationDate = -1, bool $force = false): void
    {
        if ($this->getEncryptDataInRedis($dataKey) == null || $force) {
            $this->setEncryptDataInRedisWithExpirationDate($dataKey, $dataValue, $expirationDate);
        }
    }

    private function removeDataInRedis($dataKey): void
    {
        Redis::del($dataKey);
    }
}
