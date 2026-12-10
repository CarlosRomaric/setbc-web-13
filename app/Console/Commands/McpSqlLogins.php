<?php

namespace App\Console\Commands;

use App\Services\Mcp\Sql\DataMap;
use Illuminate\Console\Command;

/**
 * ============================================================================
 *  LE SCRIPT QUI CRÉE LES COMPTES SQL DU SERVEUR MCP
 * ============================================================================
 *
 *   php artisan mcp:sql-logins > mcp_logins.sql
 *
 * Le script est GÉNÉRÉ depuis App\Services\Mcp\Sql\DataMap, pour que les DENY
 * de SQL Server (première barrière) et les contrôles PHP (seconde barrière)
 * portent toujours la même liste. Il ne contient AUCUN mot de passe : on les
 * saisit en tête du script avant de l'exécuter (SSMS), dans la base SETBC, avec
 * un compte sysadmin. QA d'abord ; la production ensuite, par le propriétaire.
 *
 * Rejouable : ce qui existe déjà n'est pas recréé, les droits sont reposés, et
 * une colonne ou une table absente de cette base est simplement sautée.
 *
 * Trois comptes :
 *   setbc_mcp_lecture        SELECT sur la liste blanche (READABLE_TABLES) ;
 *                            DENY tables bloquées, colonnes secrètes ET
 *                            colonnes personnelles
 *   setbc_mcp_lecture_perso  idem, sans le DENY des colonnes personnelles
 *   setbc_mcp_ecriture       SELECT sur la liste blanche, INSERT/UPDATE/DELETE sur les
 *                            seules tables de la décision D10 ; DENY tables
 *                            bloquées et colonnes secrètes. Les colonnes
 *                            personnelles lui restent lisibles (l'OUTPUT de la
 *                            répétition en a besoin) : PHP les masque à qui n'a
 *                            pas MCP DONNEES PERSONNELLES.
 * Tables Telescope : lisibles par les deux comptes de lecture (le contrôle
 * MCP TELESCOPE est côté PHP), refusées en écriture.
 * Aucun n'a de droit sur la structure, ni EXECUTE, ni accès à une autre base.
 */
class McpSqlLogins extends Command
{
    protected $signature = 'mcp:sql-logins';

    protected $description = 'Affiche le script T-SQL qui crée les comptes SQL du serveur MCP (à exécuter dans SSMS)';

    public const LOGINS = [
        'read' => 'setbc_mcp_lecture',
        'read_personal' => 'setbc_mcp_lecture_perso',
        'write' => 'setbc_mcp_ecriture',
    ];

    public function handle()
    {
        $this->line($this->script());

        return 0;
    }

    public function script(): string
    {
        $schema = DataMap::SCHEMA;
        $read = self::LOGINS['read'];
        $perso = self::LOGINS['read_personal'];
        $write = self::LOGINS['write'];

        $lines = [
            '-- ============================================================================',
            '--  Comptes SQL du serveur MCP de SETBC — généré par php artisan mcp:sql-logins',
            '--  le ' . now()->format('d/m/Y H:i') . ', depuis App\\Services\\Mcp\\Sql\\DataMap.',
            '--  À exécuter DANS LA BASE SETBC, avec un compte sysadmin. QA d\'abord.',
            '--  Puis, dans le .env du serveur : MCP_DB_READ_USERNAME / _PASSWORD,',
            '--  MCP_DB_READ_PERSONAL_USERNAME / _PASSWORD, MCP_DB_WRITE_USERNAME / _PASSWORD.',
            '-- ============================================================================',
            'SET NOCOUNT ON;',
            '',
            "-- 1. Les mots de passe (au moins 16 caractères ; ne pas enregistrer ce fichier une fois rempli).",
            "DECLARE @password_lecture nvarchar(128) = N'';",
            "DECLARE @password_lecture_perso nvarchar(128) = N'';",
            "DECLARE @password_ecriture nvarchar(128) = N'';",
            '',
            "IF LEN(@password_lecture) < 16 OR LEN(@password_lecture_perso) < 16 OR LEN(@password_ecriture) < 16",
            "    THROW 50000, 'Renseigner les trois mots de passe (16 caractères au moins) en tête du script.', 1;",
            "IF SCHEMA_ID('{$schema}') IS NULL",
            "    THROW 50000, 'Pas de schéma {$schema} dans cette base : est-ce bien la base SETBC ?', 1;",
            '',
            'DECLARE @sql nvarchar(max);',
            'DECLARE @logins TABLE (name sysname, password nvarchar(128));',
            "INSERT INTO @logins VALUES (N'{$read}', @password_lecture), (N'{$perso}', @password_lecture_perso), (N'{$write}', @password_ecriture);",
            '',
            '-- 2. Comptes serveur et utilisateurs de la base (schéma par défaut : ' . $schema . ').',
            'DECLARE @name sysname, @pwd nvarchar(128);',
            'DECLARE c CURSOR LOCAL FAST_FORWARD FOR SELECT name, password FROM @logins;',
            'OPEN c; FETCH NEXT FROM c INTO @name, @pwd;',
            'WHILE @@FETCH_STATUS = 0',
            'BEGIN',
            "    IF SUSER_ID(@name) IS NULL",
            "        SET @sql = N'CREATE LOGIN ' + QUOTENAME(@name) + N' WITH PASSWORD = ' + QUOTENAME(@pwd, '''')",
            "                 + N', CHECK_POLICY = ON, DEFAULT_DATABASE = ' + QUOTENAME(DB_NAME());",
            "    ELSE",
            "        SET @sql = N'ALTER LOGIN ' + QUOTENAME(@name) + N' WITH PASSWORD = ' + QUOTENAME(@pwd, '''');",
            '    EXEC (@sql);',
            "    IF USER_ID(@name) IS NULL",
            "    BEGIN",
            "        SET @sql = N'CREATE USER ' + QUOTENAME(@name) + N' FOR LOGIN ' + QUOTENAME(@name) + N' WITH DEFAULT_SCHEMA = {$schema}';",
            '        EXEC (@sql);',
            '    END',
            "    SET @sql = N'ALTER USER ' + QUOTENAME(@name) + N' WITH DEFAULT_SCHEMA = {$schema}';",
            '    EXEC (@sql);',
            '    FETCH NEXT FROM c INTO @name, @pwd;',
            'END',
            'CLOSE c; DEALLOCATE c;',
            '',
            '-- Sections 3 à 7 dans une seule transaction : pendant le script, aucune requête',
            '-- ne voit les droits retirés puis rendus sans les DENY de colonnes.',
            'SET XACT_ABORT ON;',
            'BEGIN TRANSACTION;',
            '',
            '-- 3. Lecture (pentest V1) : plus de lecture de toute la base. Les trois comptes',
            '--    ne lisent QUE les tables de la liste blanche (DataMap::READABLE_TABLES) et',
            '--    Telescope ; une table créée plus tard reste illisible tant qu\'elle n\'y est pas.',
            "IF IS_ROLEMEMBER('db_datareader', '{$read}') = 1 ALTER ROLE db_datareader DROP MEMBER [{$read}];",
            "IF IS_ROLEMEMBER('db_datareader', '{$perso}') = 1 ALTER ROLE db_datareader DROP MEMBER [{$perso}];",
            "REVOKE SELECT ON SCHEMA::[{$schema}] FROM [{$read}], [{$perso}], [{$write}];",
            '--    Rejouable : on retire d\'abord tout droit de lecture table par table, puis on',
            '--    accorde la liste du jour (une table sortie de la liste perd son droit).',
            'DECLARE @t sysname;',
            "DECLARE t CURSOR LOCAL FAST_FORWARD FOR SELECT name FROM sys.tables WHERE schema_id = SCHEMA_ID('{$schema}');",
            'OPEN t; FETCH NEXT FROM t INTO @t;',
            'WHILE @@FETCH_STATUS = 0',
            'BEGIN',
            "    SET @sql = N'REVOKE SELECT ON [{$schema}].' + QUOTENAME(@t) + N' FROM [{$read}], [{$perso}], [{$write}]';",
            '    EXEC (@sql);',
            '    FETCH NEXT FROM t INTO @t;',
            'END',
            'CLOSE t; DEALLOCATE t;',
        ];
        foreach (array_merge(DataMap::READABLE_TABLES, DataMap::TELESCOPE_TABLES) as $table) {
            $lines[] = self::ifTable($table, "GRANT SELECT ON [{$schema}].[{$table}] TO [{$read}], [{$perso}], [{$write}];");
        }
        $lines[] = '';
        $lines[] = '-- 4. Écriture : changer les seules tables de la décision D10.';

        foreach (DataMap::WRITABLE_TABLES as $table) {
            $lines[] = self::ifTable($table, "GRANT INSERT, UPDATE, DELETE ON [{$schema}].[{$table}] TO [{$write}];");
        }

        $lines[] = '';
        $lines[] = '-- 5. Tables bloquées : refusées aux trois comptes, dans tous les schémas où elles existent.';
        foreach (DataMap::BLOCKED_TABLES as $table) {
            foreach ([$schema, 'dbo'] as $tableSchema) {
                $lines[] = self::ifTable($table, "DENY SELECT, INSERT, UPDATE, DELETE ON [{$tableSchema}].[{$table}] TO [{$read}], [{$perso}], [{$write}];", $tableSchema);
            }
        }

        $lines[] = '-- Telescope : lecture seule (permission MCP TELESCOPE contrôlée par l\'application).';
        foreach (DataMap::TELESCOPE_TABLES as $table) {
            $lines[] = self::ifTable($table, "DENY INSERT, UPDATE, DELETE ON [{$schema}].[{$table}] TO [{$read}], [{$perso}], [{$write}];");
        }

        $lines[] = '';
        $lines[] = '-- 6. Colonnes secrètes : refusées aux trois comptes.';
        foreach (DataMap::SECRET_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $lines[] = self::ifColumn($table, $column, "DENY SELECT ON [{$schema}].[{$table}] ([{$column}]) TO [{$read}], [{$perso}], [{$write}];");
            }
        }

        $lines[] = '';
        $lines[] = "-- 7. Colonnes personnelles : refusées au seul compte {$read}.";
        foreach (DataMap::PERSONAL_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $lines[] = self::ifColumn($table, $column, "DENY SELECT ON [{$schema}].[{$table}] ([{$column}]) TO [{$read}];");
            }
        }

        $lines[] = '';
        $lines[] = 'COMMIT TRANSACTION;';
        $lines[] = '';
        $lines[] = '-- 8. Vérification : 0 partout sur too_much, 1 sur can_update pour l\'écriture.';
        foreach (self::LOGINS as $login) {
            $lines[] = "EXECUTE AS USER = '{$login}';";
            $lines[] = "SELECT '{$login}' AS login, IS_ROLEMEMBER('db_owner') + IS_ROLEMEMBER('db_ddladmin') + IS_ROLEMEMBER('db_datawriter')"
                . " + IS_ROLEMEMBER('db_datareader') + ISNULL(HAS_PERMS_BY_NAME('{$schema}', 'SCHEMA', 'SELECT'), 0)"
                . " + ISNULL(HAS_PERMS_BY_NAME('{$schema}', 'SCHEMA', 'ALTER'), 0) + ISNULL(HAS_PERMS_BY_NAME(DB_NAME(), 'DATABASE', 'CREATE TABLE'), 0) AS too_much,"
                . " ISNULL(HAS_PERMS_BY_NAME('{$schema}.purchases', 'OBJECT', 'UPDATE'), 0) AS can_update,"
                . " ISNULL(HAS_PERMS_BY_NAME('{$schema}.farmers', 'OBJECT', 'SELECT', 'phone', 'COLUMN'), 0) AS reads_farmer_phone;";
            $lines[] = 'REVERT;';
        }
        $lines[] = "PRINT 'Comptes MCP en place.';";

        return implode("\n", $lines);
    }

    private static function ifTable(string $table, string $statement, string $schema = DataMap::SCHEMA): string
    {
        return "IF OBJECT_ID(N'[{$schema}].[{$table}]', N'U') IS NOT NULL {$statement}";
    }

    private static function ifColumn(string $table, string $column, string $statement): string
    {
        return "IF COL_LENGTH(N'" . DataMap::SCHEMA . ".{$table}', N'{$column}') IS NOT NULL {$statement}";
    }
}
