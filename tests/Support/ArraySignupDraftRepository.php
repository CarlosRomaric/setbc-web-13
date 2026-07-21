<?php

namespace Tests\Support;

use App\Services\Signup\SignupDraftRepository;

/**
 * Brouillons d'inscription en mémoire : permet de tester les 2 étapes de
 * l'inscription sans serveur Redis.
 */
class ArraySignupDraftRepository implements SignupDraftRepository
{
    /** @var array<string, array> */
    private $drafts = [];

    public function save(string $matricule, array $data): void
    {
        $this->drafts[$matricule] = $data;
    }

    public function find(string $matricule): ?array
    {
        return $this->drafts[$matricule] ?? null;
    }

    public function exists(string $matricule): bool
    {
        return isset($this->drafts[$matricule]);
    }

    public function delete(string $matricule): void
    {
        unset($this->drafts[$matricule]);
    }
}
