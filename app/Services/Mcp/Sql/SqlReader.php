<?php

namespace App\Services\Mcp\Sql;

use App\Models\User;
use App\Support\McpAccess;
use PDO;
use PDOException;

/**
 * ============================================================================
 *  EXÉCUTER UNE LECTURE (outil run_select)
 * ============================================================================
 *
 * ReadGuard → compte de lecture (avec ou sans données personnelles selon la
 * permission) → READ UNCOMMITTED et LOCK_TIMEOUT court (ne jamais attendre
 * derrière un achat, ni le bloquer) → au plus mcp.sql.max_rows lignes → la
 * transaction est TOUJOURS annulée : même ce qui aurait passé les deux
 * barrières ne s'enregistre pas.
 */
class SqlReader
{
    private SqlConnections $connections;

    public function __construct(SqlConnections $connections)
    {
        $this->connections = $connections;
    }

    /**
     * @return array{columns: string[], rows: array, row_count: int, truncated: bool, duration_ms: int}
     *
     * @throws SqlRefused|SqlUnavailable|SqlFailed
     */
    public function run(User $user, string $sql): array
    {
        $personal = McpAccess::allows($user, McpAccess::PERSONAL_DATA);
        ReadGuard::check($sql, $personal, McpAccess::allows($user, McpAccess::TELESCOPE));
        $telescope = ReadGuard::readsTelescope($sql);

        return $this->connections->withSlot(function () use ($sql, $personal, $telescope) {
            $connection = $this->connections->connection($personal ? 'read_personal' : 'read');
            $pdo = $connection->getPdo();
            $limit = (int) config('mcp.sql.max_rows');
            $started = microtime(true);

            try {
                if ($connection->getDriverName() === 'sqlsrv') {
                    $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ UNCOMMITTED');
                    $pdo->exec('SET LOCK_TIMEOUT ' . (int) config('mcp.sql.lock_timeout_ms'));
                }
                $pdo->beginTransaction();
                try {
                    $statement = $pdo->query($sql);
                    $columns = SqlConnections::columns($statement);
                    $rows = $columns === [] ? [] : SqlConnections::fetchRows($statement, $limit + 1);
                    $statement->closeCursor();
                    if ($telescope) {
                        $rows = SecretRedactor::rows($rows);
                    }
                } finally {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                }
            } catch (PDOException $e) {
                throw new SqlFailed(self::explain($e));
            }

            return [
                'columns' => $columns,
                'rows' => array_slice($rows, 0, $limit),
                'row_count' => min(count($rows), $limit),
                'truncated' => count($rows) > $limit,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ];
        });
    }

    /** Le message du serveur aide Claude à corriger sa requête ; on y ajoute le sens des refus de droits. */
    public static function explain(PDOException $e): string
    {
        $message = preg_replace('/^SQLSTATE\[[^\]]*\]:?\s*/', '', $e->getMessage());
        $message = preg_replace('/\[Microsoft\]\[ODBC Driver \d+ for SQL Server\]\[SQL Server\]/', '', (string) $message);
        $message = trim((string) $message);

        if (stripos($message, 'timeout') !== false || ($e->errorInfo[0] ?? '') === 'HYT00') {
            return 'the query took more than ' . config('mcp.sql.query_timeout') . ' s and was cancelled; '
                . 'filter more (dates, cooperative) or aggregate';
        }
        if (stripos($message, 'permission was denied') !== false) {
            $message .= ' — this table or column is not open to the MCP server for this account (personal data or protected table).';
        }
        if (stripos($message, 'Lock request time out') !== false) {
            $message .= ' — the rows are locked by a running operation; try again in a moment.';
        }

        return mb_substr($message, 0, 1000);
    }
}
