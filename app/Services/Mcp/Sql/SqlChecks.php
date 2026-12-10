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
                $names[rtrim(strtolower($token['value']))] = true;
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

    /** Fin d'une clause FROM (au même niveau de parenthèses). */
    private const FROM_CLAUSE_END = ['WHERE', 'GROUP', 'ORDER', 'HAVING', 'UNION', 'EXCEPT', 'INTERSECT', 'OPTION', 'SELECT', 'SET', 'VALUES'];

    /** Syntaxes qui citeraient une table sans que ce contrôle la voie (revue appsec). */
    private const ALLOWLIST_FORBIDDEN = ['WINDOW', 'SYSTEM_TIME'];

    /**
     * ⚠️ LISTE BLANCHE DES TABLES (pentest V1). Chaque table citée après FROM,
     * JOIN, APPLY ou une virgule de la clause FROM doit être une table de
     * DataMap::READABLE_TABLES (ou Telescope), une CTE de la requête, une vue
     * de structure listée ou OPENJSON / STRING_SPLIT. Tout le reste est refusé.
     * Première barrière : les comptes SQL n'ont le droit de lire que ces tables.
     */
    protected static function refuseTablesOutsideAllowlist(array $tokens): void
    {
        foreach ($tokens as $token) {
            if ($token['type'] === SqlLexer::WORD && in_array($token['upper'], self::ALLOWLIST_FORBIDDEN, true)) {
                throw new SqlRefused($token['upper'] . ' is not allowed');
            }
        }
        $depths = self::depths($tokens);
        $ctes = self::cteNames($tokens, $depths);
        $count = count($tokens);
        $inFrom = [];          // profondeur => clause FROM ouverte
        $openedBy = [];        // profondeur => mot devant la parenthèse ouvrante

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            $depth = $depths[$i];

            if ($token['type'] === SqlLexer::SYMBOL && $token['value'] === '(') {
                $openedBy[$depth + 1] = $i > 0 ? $tokens[$i - 1]['upper'] : '';
                // FROM (a JOIN b ON …) : jointure entre parenthèses, la première
                // table n'est précédée d'aucun FROM / JOIN (revue appsec).
                $introducer = $i > 0 && $tokens[$i - 1]['type'] === SqlLexer::WORD
                    && in_array($tokens[$i - 1]['upper'], ['FROM', 'JOIN', 'APPLY'], true);
                $afterComma = $i > 0 && $tokens[$i - 1]['value'] === ',' && ! empty($inFrom[$depth]);
                // FROM ((a JOIN b) JOIN c) : parenthèse dans une jointure entre parenthèses.
                $nested = $i > 0 && $tokens[$i - 1]['value'] === '(' && ! empty($inFrom[$depth]);
                $introducer = $introducer || $nested;
                $next = $tokens[$i + 1] ?? null;
                if (($introducer || $afterComma) && ($next['value'] ?? '') === '(') {
                    $inFrom[$depth + 1] = true; // FROM ((a JOIN b)) : la parenthèse suivante est contrôlée
                }
                if (($introducer || $afterComma) && $next !== null
                    && ! in_array($next['upper'], ['SELECT', 'WITH', 'VALUES', '('], true)) {
                    $inFrom[$depth + 1] = true;
                    self::checkTableAt($tokens, $i + 1, $ctes);
                }
                continue;
            }
            if ($token['type'] === SqlLexer::SYMBOL && $token['value'] === ')') {
                unset($inFrom[$depth + 1], $openedBy[$depth + 1]);
                continue;
            }
            if ($token['type'] === SqlLexer::WORD && in_array($token['upper'], ['FROM', 'JOIN', 'APPLY'], true)) {
                // TRIM(' ' FROM x) : ce FROM-là ne cite pas de table.
                if ($token['upper'] === 'FROM' && ($openedBy[$depth] ?? '') === 'TRIM') {
                    continue;
                }
                $inFrom[$depth] = true;
                self::checkTableAt($tokens, $i + 1, $ctes);
                continue;
            }
            if (empty($inFrom[$depth])) {
                continue;
            }
            $forOutput = $token['upper'] === 'FOR'
                && in_array($tokens[$i + 1]['upper'] ?? '', ['JSON', 'XML', 'BROWSE'], true);
            if ($token['type'] === SqlLexer::WORD && ($forOutput || in_array($token['upper'], self::FROM_CLAUSE_END, true))) {
                unset($inFrom[$depth]);
            } elseif ($token['type'] === SqlLexer::SYMBOL && $token['value'] === ',') {
                self::checkTableAt($tokens, $i + 1, $ctes);
            }
        }
    }

    /** La table citée à partir du jeton $j. */
    private static function checkTableAt(array $tokens, int $j, array $ctes): void
    {
        $token = $tokens[$j] ?? null;
        if ($token === null) {
            throw new SqlRefused('a table name is missing after FROM / JOIN');
        }
        if ($token['type'] === SqlLexer::SYMBOL && $token['value'] === '(') {
            return; // sous-requête ou VALUES : ses propres FROM sont contrôlés
        }
        if (! SqlLexer::isName($token)) {
            throw new SqlRefused('only SETBC tables may follow FROM / JOIN');
        }

        $first = rtrim(strtolower($token['value']));
        $dotted = ($tokens[$j + 1]['value'] ?? '') === '.' && isset($tokens[$j + 2]) && SqlLexer::isName($tokens[$j + 2]);
        if ($dotted) {
            $schema = $first;
            $name = rtrim(strtolower($tokens[$j + 2]['value']));
            $next = $tokens[$j + 3]['value'] ?? '';
        } else {
            $schema = null;
            $name = $first;
            $next = $tokens[$j + 1]['value'] ?? '';
        }

        if ($next === '(' && $tokens[$j + ($dotted ? 3 : 1)]['type'] === SqlLexer::SYMBOL) {
            if ($schema === null && in_array($name, DataMap::TABLE_FUNCTIONS, true)) {
                return;
            }
            throw new SqlRefused("function {$name} may not be used as a table (only OPENJSON and STRING_SPLIT)");
        }

        if ($schema !== null && isset(DataMap::METADATA_VIEWS[$schema])) {
            if (in_array($name, DataMap::METADATA_VIEWS[$schema], true)) {
                return;
            }
            throw new SqlRefused("{$schema}.{$name} may not be used; structure views allowed: "
                . 'INFORMATION_SCHEMA.TABLES / COLUMNS, sys.tables / columns');
        }
        if ($schema !== null && $schema !== DataMap::SCHEMA) {
            throw new SqlRefused("schema {$schema} may not be used here");
        }
        if ($schema === null && isset($ctes[$name])) {
            return;
        }
        if (in_array($name, DataMap::READABLE_TABLES, true) || in_array($name, DataMap::TELESCOPE_TABLES, true)) {
            return;
        }

        throw new SqlRefused("table {$name} is not open to the MCP server (only the SETBC business tables are; "
            . 'see setbc_guide)');
    }

    /**
     * Les noms des CTE : « nom AS ( » ou « nom (colonnes) AS ( » au premier niveau.
     *
     * @return array<string, true>
     */
    private static function cteNames(array $tokens, array $depths): array
    {
        if (($tokens[0]['upper'] ?? '') !== 'WITH') {
            return [];
        }
        $names = [];
        $count = count($tokens);
        for ($i = 1; $i < $count; $i++) {
            if ($depths[$i] === 0 && $tokens[$i]['upper'] === 'SELECT') {
                break; // les CTE sont toutes déclarées avant la requête principale
            }
            $previous = $tokens[$i - 1];
            $declares = $previous['upper'] === 'WITH' || ($previous['value'] === ',' && $depths[$i - 1] === 0);
            if ($depths[$i] !== 0 || ! $declares || ! SqlLexer::isName($tokens[$i])) {
                continue;
            }
            $k = $i + 1;
            if (($tokens[$k]['value'] ?? '') === '(') {
                while ($k < $count && ! ($tokens[$k]['value'] === ')' && $depths[$k] === 0)) {
                    $k++;
                }
                $k++;
            }
            if (($tokens[$k]['upper'] ?? '') === 'AS' && ($tokens[$k + 1]['value'] ?? '') === '(') {
                $names[rtrim(strtolower($tokens[$i]['value']))] = true;
            }
        }

        return $names;
    }

    private static function isSetbcTable(string $table): bool
    {
        return in_array($table, DataMap::WRITABLE_TABLES, true)
            || array_key_exists($table, DataMap::PERSONAL_COLUMNS)
            || in_array($table, DataMap::BLOCKED_TABLES, true);
    }
}
