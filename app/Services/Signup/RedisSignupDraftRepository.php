<?php

namespace App\Services\Signup;

use Illuminate\Support\Facades\Redis;

/**
 * Stockage Redis des brouillons d'inscription.
 *
 * Seule classe à connaître le préfixe de clé et la durée de vie. Le préfixe
 * « formCoop: » est repris de l'existant pour rester compatible avec les
 * brouillons déjà en base et avec routes/api.php (vérification de matricule).
 */
class RedisSignupDraftRepository implements SignupDraftRepository
{
    private const PREFIX = 'formCoop:';

    /** 24 h, comme le TTL historique. */
    private const TTL_SECONDS = 86400;

    private function key(string $matricule): string
    {
        return self::PREFIX . $matricule;
    }

    public function save(string $matricule, array $data): void
    {
        Redis::setex($this->key($matricule), self::TTL_SECONDS, json_encode($data));
    }

    public function find(string $matricule): ?array
    {
        $payload = Redis::get($this->key($matricule));

        if (empty($payload)) {
            return null;
        }

        $draft = json_decode($payload, true);

        return is_array($draft) ? $draft : null;
    }

    public function exists(string $matricule): bool
    {
        return (bool) Redis::exists($this->key($matricule));
    }

    public function delete(string $matricule): void
    {
        Redis::del($this->key($matricule));
    }
}
