<?php

namespace App\Services\Mcp\Sql;

use App\Support\McpAccess;

/**
 * Les contrôles lexicaux communs à la lecture (ReadGuard) et à l'écriture
 * (WriteGuard). Voir SqlLexer pour ce que « lexical » veut dire, et pourquoi ce
 * n'est que la seconde barrière.
 */
abstract class SqlChecks
{
    /** Ce qui exécute, administre, sort de la base ou ouvre une autre instruction. */
    protected const FORBIDDEN_WORDS = [
        'EXEC', 'EXECUTE', 'MERGE', 'CREATE', 'DROP', 'ALTER', 'TRUNCATE', 'GRANT', 'DENY', 'REVOKE',
        'OPENQUERY', 'OPENROWSET', 'OPENDATASOURCE', 'OPENXML', 'WAITFOR', 'DBCC', 'SHUTDOWN', 'BACKUP',
        'RESTORE', 'USE', 'DECLARE', 'BEGIN', 'COMMIT', 'ROLLBACK', 'SAVE', 'KILL', 'BULK', 'RECONFIGURE',
        'PRINT', 'RAISERROR', 'THROW', 'GOTO', 'IF', 'WHILE', 'RETURN', 'CHECKPOINT', 'READTEXT',
        'WRITETEXT', 'UPDATETEXT', 'SETUSER', 'REVERT', 'GO', 'CURSOR',
        // Pas FETCH : OFFSET … FETCH NEXT n ROWS ONLY est une lecture ; un curseur
        // demanderait DECLARE, déjà refusé.
    ];

    /** Verrous plus forts que la lecture sale (incident du 18/09 : ne jamais bloquer la production). */
    protected const LOCK_HINTS = [
        'XLOCK', 'UPDLOCK', 'HOLDLOCK', 'TABLOCK', 'TABLOCKX', 'PAGLOCK', 'ROWLOCK', 'SERIALIZABLE',
        'REPEATABLEREAD', 'READCOMMITTED', 'READCOMMITTEDLOCK', 'READPAST', 'SNAPSHOT',
    ];

    /**
     * Découpe et retire le « ; » final. Un « ; » ailleurs = plusieurs instructions.
     *
     * @return array<int, array>
     */
    protected static function statementTokens(string $sql): array
    {
        $tokens = SqlLexer::tokenize($sql);
        while ($tokens !== [] && end($tokens)['value'] === ';') {
            array_pop($tokens);
        }
        if ($tokens === []) {
            throw new SqlRefused('empty statement');
        }
        foreach ($tokens as $token) {
            if ($token['type'] === SqlLexer::SYMBOL && $token['value'] === ';') {
                throw new SqlRefused('send exactly one statement (no ";" in the middle)');
            }
        }

        return $tokens;
    }

    protected static function refuseForbiddenWords(array $tokens, array $extra = []): void
    {
        $forbidden = array_merge(self::FORBIDDEN_WORDS, self::LOCK_HINTS, $extra);
        foreach ($tokens as $token) {
            if ($token['type'] !== SqlLexer::WORD) {
                continue;
            }
            if (in_array($token['upper'], $forbidden, true)) {
                throw new SqlRefused($token['upper'] . ' is not allowed');
            }
            $lower = strtolower($token['value']);
            if (strpos($lower, 'xp_') === 0 || strpos($lower, 'sp_') === 0) {
                throw new SqlRefused('system procedures are not allowed');
            }
            if ($lower[0] === '#') {
                throw new SqlRefused('temporary tables are not allowed');
            }
        }
    }

    /** a.b.c ou a..b : une autre base, un autre serveur. Les alias suffisent (p.id). */
    protected static function refuseThreePartNames(array $tokens): void
    {
        $count = count($tokens);
        for ($i = 0; $i + 2 < $count; $i++) {
            $dot = $tokens[$i + 1]['value'] === '.' && $tokens[$i + 1]['type'] === SqlLexer::SYMBOL;
            if (! SqlLexer::isName($tokens[$i]) || ! $dot) {
                continue;
            }
            if ($tokens[$i + 2]['value'] === '.') {
                throw new SqlRefused('only the SETBC database may be used (a..b names are not allowed)');
            }
            $secondDot = $i + 3 < $count && $tokens[$i + 3]['value'] === '.' && $tokens[$i + 3]['type'] === SqlLexer::SYMBOL;
            if (SqlLexer::isName($tokens[$i + 2]) && $secondDot) {
                throw new SqlRefused('names with three parts or more are not allowed; use the table name or an alias');
            }
        }
    }

    /**
     * Les noms (mots non réservés et identifiants entre crochets), en minuscules.
     *
     * @return array<string, true>
     */
    protected static function names(array $tokens): array
    {
        $names = [];
        foreach ($tokens as $token) {
            if (SqlLexer::isName($token)) {
                $names[strtolower($token['value'])] = true;
            }
        }

        return $names;
    }

    /** Tables bloquées et colonnes secrètes, pour tout le monde. */
    protected static function refuseBlockedAndSecret(array $names): void
    {
        foreach (DataMap::BLOCKED_TABLES as $table) {
            if (isset($names[$table])) {
                throw new SqlRefused("table {$table} may not be used");
            }
        }
        foreach (DataMap::SECRET_COLUMNS as $table => $columns) {
            if (! isset($names[$table])) {
                continue;
            }
            foreach ($columns as $column) {
                if (isset($names[$column])) {
                    throw new SqlRefused("column {$column} is secret");
                }
            }
        }
    }

    /** Un schéma devant une table SETBC : seulement setbc_ci (ou information_schema / sys pour la structure). */
    protected static function refuseOtherSchemas(array $tokens, array $allowed): void
    {
        $count = count($tokens);
        for ($i = 0; $i + 2 < $count; $i++) {
            if (! SqlLexer::isName($tokens[$i]) || $tokens[$i + 1]['value'] !== '.') {
                continue;
            }
            $schema = strtolower($tokens[$i]['value']);
            $table = strtolower($tokens[$i + 2]['value']);
            if (in_array($schema, ['dbo', 'guest'], true) && self::isSetbcTable($table)) {
                throw new SqlRefused("use {$table} or " . DataMap::SCHEMA . ".{$table}; the dbo tables are empty stubs");
            }
            if (in_array($schema, ['sys', 'information_schema', 'dbo', 'guest'], true) && ! in_array($schema, $allowed, true)) {
                throw new SqlRefused("schema {$schema} may not be used here");
            }
        }
    }

    /** Colonnes personnelles (et SELECT * sur leurs tables) : seulement avec MCP DONNEES PERSONNELLES. */
    protected static function refusePersonal(array $tokens, array $names): void
    {
        $guarded = [];
        foreach (DataMap::PERSONAL_COLUMNS as $table => $columns) {
            if (! isset($names[$table])) {
                continue;
            }
            $guarded[] = $table;
            foreach ($columns as $column) {
                if (isset($names[$column])) {
                    throw new SqlRefused("column {$column} ({$table}) is personal data; this account does not have the "
                        . McpAccess::PERSONAL_DATA . ' permission. Leave it out.');
                }
            }
        }

        if ($guarded !== [] && self::hasSelectStar($tokens)) {
            throw new SqlRefused('SELECT * is not allowed on ' . implode(', ', $guarded)
                . ' (it would return personal data); name the columns');
        }
    }

    /** « * » qui ramène des colonnes : SELECT *, t.*, TOP 5 * — pas COUNT(*) ni a * b. */
    protected static function hasSelectStar(array $tokens): bool
    {
        $count = count($tokens);
        foreach ($tokens as $i => $token) {
            if ($token['type'] !== SqlLexer::SYMBOL || $token['value'] !== '*') {
                continue;
            }
            $previous = $tokens[$i - 1]['value'] ?? '';
            $next = $i + 1 < $count ? $tokens[$i + 1] : null;
            if ($previous === '.' || $next === null || $next['value'] === ',' || $next['upper'] === 'FROM') {
                return true;
            }
        }

        return false;
    }

    /**
     * Profondeur de parenthèses avant chaque jeton.
     *
     * @return array<int, int>
     */
    protected static function depths(array $tokens): array
    {
        $depth = 0;
        $depths = [];
        foreach ($tokens as $i => $token) {
            if ($token['value'] === ')' && $token['type'] === SqlLexer::SYMBOL) {
                $depth--;
            }
            $depths[$i] = $depth;
            if ($token['value'] === '(' && $token['type'] === SqlLexer::SYMBOL) {
                $depth++;
            }
        }
        if ($depth !== 0) {
            throw new SqlRefused('unbalanced parentheses');
        }

        return $depths;
    }

    private static function isSetbcTable(string $table): bool
    {
        return in_array($table, DataMap::WRITABLE_TABLES, true)
            || array_key_exists($table, DataMap::PERSONAL_COLUMNS)
            || in_array($table, DataMap::BLOCKED_TABLES, true);
    }
}
