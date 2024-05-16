<?php

namespace App\Traits;

use Illuminate\Support\Facades\Redis;

trait RedisTrait
{

    private function setDataInRedisWithExpirationDate(string $dataKey, string $dataValue, int $expirationDate = -1): void
    {
        Redis::setex($dataKey, $expirationDate, $dataValue);
    }

    private function getDataInRedis(string $dataKey): object | array | string | null
    {
        return Redis::get($dataKey);
    }

    private function storeDataInRedisIfDoesNotExist(string $dataKey, string $dataValue, int $expirationDate = -1, bool $force = false): void
    {
        if ($this->getDataInRedis($dataKey) == null || $force) {
            $this->setDataInRedisWithExpirationDate($dataKey, $dataValue, $expirationDate);
        }
    }

    private function removeDataInRedis($dataKey): void
    {
        Redis::del($dataKey);
    }
}
