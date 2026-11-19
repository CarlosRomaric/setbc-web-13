<?php

namespace App\Support;

use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Support\Str;
use Throwable;

/**
 * Interblocages (deadlocks) et attentes de verrou trop longues.
 *
 * Le 19/11/2026, un scan TPE (findByCode) et deux mises en pause du même
 * chargement, relâchés ensemble à la fin d'un gel de chargements, ont été
 * choisis comme victimes d'un deadlock SQL Server (40001) : trois erreurs 500
 * en 7 s pour une seule opération que SQL Server demande simplement de rejouer.
 */
class Interblocage
{
    use DetectsConcurrencyErrors {
        causedByConcurrencyError as private parConcurrence;
    }

    /**
     * Deadlock (SQL Server, MySQL) ou délai de verrou dépassé (SET LOCK_TIMEOUT
     * de SQL Server, innodb_lock_wait_timeout de MySQL).
     */
    public static function estCause(Throwable $e): bool
    {
        return (new self())->parConcurrence($e)
            || Str::contains($e->getMessage(), 'Lock request time out period exceeded');
    }

    /**
     * Exécute $operation et la rejoue après un interblocage, au plus $essais
     * fois en tout. Toute autre erreur remonte aussitôt.
     *
     * À réserver aux opérations qui ne sont pas dans une transaction ouverte :
     * dans une transaction, SQL Server a déjà tout annulé, c'est la transaction
     * entière qu'il faut rejouer (DB::transaction($callback, $essais)).
     *
     * @return mixed
     */
    public static function rejouer(callable $operation, int $essais = 3, int $pauseMs = 100)
    {
        return retry($essais, $operation, $pauseMs, function (Throwable $e) {
            return static::estCause($e);
        });
    }
}
