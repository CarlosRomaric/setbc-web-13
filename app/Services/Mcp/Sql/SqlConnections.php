<?php

namespace App\Services\Mcp\Sql;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PDO;

/**
 * ============================================================================
 *  LES COMPTES SQL DU SERVEUR MCP — JAMAIS CELUI DE L'APPLICATION
 * ============================================================================
 *
 * Trois connexions, construites sur la connexion de l'application (même
 * serveur, même base) mais avec LEURS identifiants (config/mcp.php, .env) :
 *   - read           : lecture seule, colonnes personnelles refusées (DENY) ;
 *   - read_personal  : lecture seule, colonnes personnelles permises ;
 *   - write          : INSERT/UPDATE/DELETE sur les tables de la décision D10.
 * Comptes créés par database/sql/mcp_logins.sql. Sans identifiants, l'outil
 * répond « non configuré » — il ne retombe JAMAIS sur le compte de l'application.
 *
 * Avant chaque requête (SQL Server seulement) :
 *   1. le SERVEUR : SERVERPROPERTY('MachineName') = SETBC-PROD est refusé tant
 *      que MCP_ALLOW_PRODUCTION_DB n'est pas vrai (@@SERVERNAME, périmé, dit
 *      SETBC-QUAL en production) ;
 *   2. les DROITS du compte (résultat gardé 10 min) : un compte de lecture qui
 *      pourrait écrire, ou un compte d'écriture qui pourrait changer la
 *      structure, est refusé.
 * Et pas plus de mcp.sql.slots requêtes à la fois, sur tous les processus PHP
 * (incident du 18/09 : ne jamais saturer la base de production).
 */
class SqlConnections
{
    public const ROLES = ['read', 'read_personal', 'write'];

    private const READ_PROBE = <<<'SQL'
SELECT ISNULL(IS_SRVROLEMEMBER('sysadmin'), 0) + ISNULL(IS_ROLEMEMBER('db_owner'), 0)
     + ISNULL(IS_ROLEMEMBER('db_datawriter'), 0) + ISNULL(IS_ROLEMEMBER('db_ddladmin'), 0)
     + ISNULL(IS_ROLEMEMBER('db_datareader'), 0)
     + ISNULL(HAS_PERMS_BY_NAME('setbc_ci', 'SCHEMA', 'SELECT'), 0)
     + ISNULL(HAS_PERMS_BY_NAME('setbc_ci', 'SCHEMA', 'INSERT'), 0)
     + ISNULL(HAS_PERMS_BY_NAME('setbc_ci', 'SCHEMA', 'UPDATE'), 0)
     + ISNULL(HAS_PERMS_BY_NAME('setbc_ci', 'SCHEMA', 'DELETE'), 0)
     + ISNULL(HAS_PERMS_BY_NAME('setbc_ci', 'SCHEMA', 'ALTER'), 0)
     + ISNULL(HAS_PERMS_BY_NAME(DB_NAME(), 'DATABASE', 'CREATE TABLE'), 0) AS too_much,
       1 AS can_work
SQL;

    private const WRITE_PROBE = <<<'SQL'
SELECT ISNULL(IS_SRVROLEMEMBER('sysadmin'), 0) + ISNULL(IS_ROLEMEMBER('db_owner'), 0)
     + ISNULL(IS_ROLEMEMBER('db_ddladmin'), 0)
     + ISNULL(IS_ROLEMEMBER('db_datareader'), 0)
     + ISNULL(HAS_PERMS_BY_NAME('setbc_ci', 'SCHEMA', 'SELECT'), 0)
     + ISNULL(HAS_PERMS_BY_NAME('setbc_ci', 'SCHEMA', 'ALTER'), 0)
     + ISNULL(HAS_PERMS_BY_NAME(DB_NAME(), 'DATABASE', 'CREATE TABLE'), 0) AS too_much,
       ISNULL(HAS_PERMS_BY_NAME('setbc_ci.purchases', 'OBJECT', 'UPDATE'), 0) AS can_work
SQL;

    /** La connexion Laravel du rôle, prête (serveur et droits vérifiés). */
    public function connection(string $role): Connection
    {
        $name = $this->register($role);
        $connection = DB::connection($name);

        if ($connection->getDriverName() === 'sqlsrv') {
            $this->guardServer($connection);
            $this->guardPrivileges($connection, $role);
        }

        return $connection;
    }

    public function isConfigured(string $role): bool
    {
        return (string) config("mcp.sql.logins.{$role}.username") !== '';
    }

    /**
     * Exécute $work dans un des mcp.sql.slots créneaux ; attend au plus
     * mcp.sql.queue_wait secondes qu'un créneau se libère.
     */
    public function withSlot(callable $work)
    {
        $slots = max(1, (int) config('mcp.sql.slots'));
        $deadline = microtime(true) + (float) config('mcp.sql.queue_wait');
        $ttl = (int) config('mcp.sql.query_timeout') + 15;

        do {
            for ($i = 0; $i < $slots; $i++) {
                $lock = Cache::lock("mcp:sql:slot:{$i}", $ttl);
                if ($lock->get()) {
                    try {
                        return $work();
                    } finally {
                        $lock->release();
                    }
                }
            }
            usleep(200000);
        } while (microtime(true) < $deadline);

        throw new SqlUnavailable('too many queries are running; try again in a moment');
    }

    private function register(string $role): string
    {
        if (! in_array($role, self::ROLES, true)) {
            throw new SqlUnavailable("unknown SQL role {$role}");
        }
        if (! $this->isConfigured($role)) {
            throw new SqlUnavailable("the {$role} SQL login of the MCP server is not configured on this server "
                . '(MCP_DB_' . strtoupper($role) . '_USERNAME); ask the SETBC team');
        }

        $name = "mcp_{$role}";
        if (config("database.connections.{$name}") === null) {
            $base = config('database.connections.' . config('mcp.sql.base_connection'));
            if (! is_array($base)) {
                throw new SqlUnavailable('the base database connection of the MCP server is missing');
            }
            $timeout = (int) config('mcp.sql.query_timeout');
            $options = $base['options'] ?? [];
            foreach (['PDO::SQLSRV_ATTR_QUERY_TIMEOUT', 'PDO::DBLIB_ATTR_QUERY_TIMEOUT'] as $constant) {
                if (defined($constant)) {
                    $options[constant($constant)] = $timeout;
                }
            }

            config(["database.connections.{$name}" => array_merge($base, [
                'username' => config("mcp.sql.logins.{$role}.username"),
                'password' => config("mcp.sql.logins.{$role}.password"),
                'options' => $options,
            ])]);
        }

        return $name;
    }

    private function guardServer(Connection $connection): void
    {
        $machine = (string) $connection->selectOne("SELECT CAST(SERVERPROPERTY('MachineName') AS nvarchar(128)) AS machine")->machine;
        if (strcasecmp($machine, (string) config('mcp.sql.production_machine')) === 0 && ! config('mcp.sql.allow_production')) {
            throw new SqlUnavailable("refusing to query {$machine} (production) from a server where MCP_ALLOW_PRODUCTION_DB is not set");
        }
    }

    private function guardPrivileges(Connection $connection, string $role): void
    {
        $key = 'mcp:sql:probe:' . $role . ':' . sha1((string) config("mcp.sql.logins.{$role}.username"));
        $probe = Cache::remember($key, 600, function () use ($connection, $role) {
            $row = $connection->selectOne($role === 'write' ? self::WRITE_PROBE : self::READ_PROBE);

            return ['too_much' => (int) $row->too_much, 'can_work' => (int) $row->can_work];
        });

        if ($probe['too_much'] !== 0 && ! config('mcp.sql.accept_privileged_login')) {
            Cache::forget($key);
            throw new SqlUnavailable($role === 'write'
                ? 'the MCP write login can change the database structure; refusing (see database/sql/mcp_logins.sql)'
                : 'the MCP read login can write; refusing (see database/sql/mcp_logins.sql)');
        }
        if ($probe['can_work'] !== 1) {
            Cache::forget($key);
            throw new SqlUnavailable('the MCP write login cannot update setbc_ci.purchases; check its grants');
        }
    }

    /** Une valeur de ligne, sûre pour JSON : les binaires deviennent 0x…. */
    public static function cell($value)
    {
        if (is_string($value) && ! mb_check_encoding($value, 'UTF-8')) {
            return '0x' . strtoupper(bin2hex($value));
        }
        if (is_resource($value)) {
            return '0x' . strtoupper(bin2hex((string) stream_get_contents($value)));
        }

        return $value;
    }

    /** @return string[] noms des colonnes du résultat */
    public static function columns(\PDOStatement $statement): array
    {
        $columns = [];
        for ($i = 0, $n = $statement->columnCount(); $i < $n; $i++) {
            $meta = $statement->getColumnMeta($i);
            $columns[] = (string) ($meta['name'] ?? "col{$i}");
        }

        return $columns;
    }

    public static function fetchRows(\PDOStatement $statement, int $limit): array
    {
        $rows = [];
        while (count($rows) < $limit && ($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
            $rows[] = array_map([self::class, 'cell'], $row);
        }

        return $rows;
    }
}
