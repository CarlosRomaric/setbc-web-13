<?php

namespace App\Traits;


use App\Constants\RedisConstant;

trait TokenTreatment
{
    use RedisTrait;

    private function treatBearerToken($token): bool | string
    {
        $access_token = json_decode($token)?->access_token;

        if (!$access_token) {
            return false;
        }

        $this->storeEncryptDataInRedisIfDoesNotExist(
            RedisConstant::PUSH_ACCESS_TOKEN_KEY,
            $access_token,
            (int) json_decode($token)->expires_in - RedisConstant::BEARER_TOKEN_MALUS
        );

        return $access_token;
    }
}
