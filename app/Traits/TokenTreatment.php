<?php

namespace App\Traits;


use App\Constants\RedisConstant;

trait TokenTreatment
{
    use RedisTrait;
//    const BEARER_TOKEN_MALUS = 300;

    private function treatBearerToken($token): bool | string
    {
        $access_token = json_decode($token)?->access_token;

        if (!$access_token) {
            return false;
        }

        $this->storeEncryptDataInRedisIfDoesNotExist(
            RedisConstant::PUSH_ACCESS_TOKEN_KEY,
            $access_token,
            (int) json_decode($token)->expires_in -  300
        );

        return $access_token;
    }
}
