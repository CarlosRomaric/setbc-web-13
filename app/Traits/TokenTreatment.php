<?php

namespace App\Traits;

use App\Enums\RedisKey;

trait TokenTreatment
{
    use RedisTrait;
    const BEARER_TOKEN_MALUS = 300;

    private function treatBearerToken($token): bool | string
    {
        $access_token = json_decode($token)?->token_type." ".json_decode($token)?->access_token;

        if (!$access_token) {
            return false;
        }

        $this->storeEncryptDataInRedisIfDoesNotExist(
            RedisKey::PANELYS_ACCESS_TOKEN->value,
            $access_token,
            (int) json_decode($token)->expires_in - self::BEARER_TOKEN_MALUS
        );

        return $access_token;
    }
}
