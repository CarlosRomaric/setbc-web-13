<?php

namespace App\Services\Signup;

/**
 * Brouillon d'inscription d'une coopérative, entre l'étape 1 et l'étape 2.
 *
 * L'identité manipulée est TOUJOURS le matricule nu. La façon de le stocker
 * (préfixe de clé, durée de vie, moteur) est un détail d'implémentation qui ne
 * doit fuir ni dans les contrôleurs, ni dans les vues.
 */
interface SignupDraftRepository
{
    /** Enregistre (ou écrase) le brouillon de ce matricule. */
    public function save(string $matricule, array $data): void;

    /** Brouillon de ce matricule, ou null s'il n'existe pas / a expiré. */
    public function find(string $matricule): ?array;

    public function exists(string $matricule): bool;

    public function delete(string $matricule): void;
}
