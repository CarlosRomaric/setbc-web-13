<?php

namespace Tests\Unit\Support;

use App\Support\Interblocage;
use Illuminate\Database\QueryException;
use PDOException;
use RuntimeException;
use Tests\TestCase;

/**
 * ============================================================================
 *  REJOUER UNE REQUÊTE VICTIME D'UN DEADLOCK, ET SEULEMENT DANS CE CAS
 * ============================================================================
 *
 * 19/11/2026 : un scan TPE (findByCode) victime d'un deadlock SQL Server
 * (40001) renvoyait une 500, alors que SQL Server demande seulement de rejouer.
 */
class InterblocageTest extends TestCase
{
    public function test_un_deadlock_est_rejoue_jusqu_au_succes(): void
    {
        $appels = 0;

        $resultat = Interblocage::rejouer(function () use (&$appels) {
            if (++$appels < 3) {
                throw $this->erreur('Transaction (Process ID 77) was deadlocked on lock resources with another process and has been chosen as the deadlock victim. Rerun the transaction.', 40001);
            }

            return 'enregistré';
        }, 3, 0);

        $this->assertSame('enregistré', $resultat);
        $this->assertSame(3, $appels);
    }

    public function test_au_dela_des_essais_le_deadlock_remonte(): void
    {
        $appels = 0;

        try {
            Interblocage::rejouer(function () use (&$appels) {
                $appels++;
                throw $this->erreur('chosen as the deadlock victim', 40001);
            }, 3, 0);
            $this->fail('Le deadlock aurait dû remonter.');
        } catch (QueryException $e) {
            $this->assertSame(3, $appels);
        }
    }

    public function test_une_autre_erreur_n_est_pas_rejouee(): void
    {
        $appels = 0;

        try {
            Interblocage::rejouer(function () use (&$appels) {
                $appels++;
                throw $this->erreur("Violation of UNIQUE KEY constraint 'chargements\$reference'.", 23000);
            }, 3, 0);
            $this->fail('La violation de contrainte aurait dû remonter.');
        } catch (QueryException $e) {
            $this->assertSame(1, $appels);
        }

        $this->assertFalse(Interblocage::estCause(new RuntimeException('Attempt to read property "quantity" on null')));
    }

    public function test_un_delai_de_verrou_depasse_est_reconnu(): void
    {
        // SET LOCK_TIMEOUT de SQL Server (erreur 1222) et innodb_lock_wait_timeout de MySQL (1205).
        $this->assertTrue(Interblocage::estCause($this->erreur('[SQL Server]Lock request time out period exceeded.', 0)));
        $this->assertTrue(Interblocage::estCause($this->erreur('Lock wait timeout exceeded; try restarting transaction', 0)));
    }

    private function erreur(string $message, int $code): QueryException
    {
        return new QueryException('update [chargements] set [status] = ?', ['Démarré'], new PDOException($message, $code));
    }
}
