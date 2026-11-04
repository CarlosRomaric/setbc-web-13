<?php

namespace App\Services\Mcp\Sql;

use PDO;
use PDOException;

/**
 * ============================================================================
 *  RÉPÉTER, PUIS EXÉCUTER, UNE ÉCRITURE PROPOSÉE PAR CLAUDE
 * ============================================================================
 *
 * Reprise de db/writer.py du serveur du Mac mini.
 *
 * RÉPÉTITION (propose_write) : les instructions, munies de l'OUTPUT du service
 * (WriteGuard), passent dans une transaction TOUJOURS annulée. On garde les
 * lignes avant / après de chacune. Plafonds : mcp.sql.max_rows_per_statement
 * et mcp.sql.max_rows_per_proposal (décision D8).
 *
 * EXÉCUTION (confirmation dans le back-office, voir ProposalService) : les
 * mêmes instructions, dans le même ordre, dans UNE transaction. Si l'une change
 * un autre nombre de lignes qu'à la répétition (les données ont bougé entre
 * temps), tout est annulé (SqlMismatch) ; sinon COMMIT.
 *
 * SET XACT_ABORT ON : la moindre erreur annule toute la transaction côté
 * serveur. SQL Server uniquement (la syntaxe OUTPUT est T-SQL).
 */
class SqlWriter
{
    private SqlConnections $connections;

    public function __construct(SqlConnections $connections)
    {
        $this->connections = $connections;
    }

    /**
     * @param  array  $checked  sortie de WriteGuard::checkAll
     * @return array  une entrée par instruction : $checked + columns, before, after, rows
     */
    public function rehearse(array $checked): array
    {
        $results = $this->run($checked, false, null);

        $total = 0;
        foreach ($results as $i => $result) {
            $total += $result['rows'];
            if ($result['rows'] > (int) config('mcp.sql.max_rows_per_statement')) {
                throw new SqlRefused('statement ' . ($i + 1) . " would change {$result['rows']} rows; the limit is "
                    . config('mcp.sql.max_rows_per_statement') . ' (nothing was changed)');
            }
        }
        if ($total > (int) config('mcp.sql.max_rows_per_proposal')) {
            throw new SqlRefused("{$total} rows in total; the limit is " . config('mcp.sql.max_rows_per_proposal') . ' (nothing was changed)');
        }

        return $results;
    }

    /** Rejoue la répétition et valide ; SqlMismatch si un nombre de lignes diffère. */
    public function execute(array $rehearsal): array
    {
        return $this->run($rehearsal, true, array_column($rehearsal, 'rows'));
    }

    private function run(array $statements, bool $commit, ?array $expected): array
    {
        return $this->connections->withSlot(function () use ($statements, $commit, $expected) {
            $connection = $this->connections->connection('write');
            if ($connection->getDriverName() !== 'sqlsrv') {
                throw new SqlUnavailable('writes need SQL Server (OUTPUT clause)');
            }
            $pdo = $connection->getPdo();

            try {
                $pdo->exec('SET XACT_ABORT ON');
                $pdo->exec('SET LOCK_TIMEOUT ' . (int) config('mcp.sql.lock_timeout_ms'));
                $pdo->beginTransaction();
                try {
                    $results = [];
                    foreach (array_values($statements) as $i => $write) {
                        $results[] = $this->one($pdo, $write);
                        if ($expected !== null && $results[$i]['rows'] !== (int) $expected[$i]) {
                            throw new SqlMismatch('statement ' . ($i + 1) . " would now change {$results[$i]['rows']} rows instead of "
                                . "{$expected[$i]}; the data changed since the proposal. Nothing was changed: review and propose again.");
                        }
                    }
                    if ($commit) {
                        $pdo->commit();
                    }

                    return $results;
                } finally {
                    // Après une répétition ou une erreur ; sans effet après un COMMIT.
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                }
            } catch (PDOException $e) {
                throw new SqlFailed(SqlReader::explain($e) . ' Nothing was changed.');
            }
        });
    }

    private function one(PDO $pdo, array $write): array
    {
        $statement = $pdo->query($write['rehearsal_sql']);
        $columns = SqlConnections::columns($statement);
        $rows = $columns === [] ? [] : SqlConnections::fetchRows($statement, PHP_INT_MAX);
        $statement->closeCursor();

        $before = $after = [];
        if ($write['kind'] === 'update') {
            // OUTPUT deleted.*, inserted.* : deux moitiés de même largeur.
            $half = intdiv(count($columns), 2);
            $columns = array_slice($columns, 0, $half);
            foreach ($rows as $row) {
                $before[] = array_slice($row, 0, $half);
                $after[] = array_slice($row, $half);
            }
        } elseif ($write['kind'] === 'delete') {
            $before = $rows;
        } else {
            $after = $rows;
        }

        return array_merge($write, [
            'columns' => $columns,
            'before' => $before,
            'after' => $after,
            'rows' => count($rows),
        ]);
    }
}
