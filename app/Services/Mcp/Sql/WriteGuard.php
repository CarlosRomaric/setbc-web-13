<?php

namespace App\Services\Mcp\Sql;

/**
 * ============================================================================
 *  UNE ÉCRITURE PROPOSÉE PAR CLAUDE (outil propose_write)
 * ============================================================================
 *
 * Reprise de db/writecheck.py du serveur du Mac mini, en lexical. Chaque
 * instruction est UN INSERT, UPDATE ou DELETE :
 *   - sur une table de DataMap::WRITABLE_TABLES (décision D10), alias résolus
 *     (DELETE ci FROM chargement_items ci …) ;
 *   - avec un WHERE (au premier niveau) pour UPDATE et DELETE ;
 *   - sans CTE, ni indicateur de table, ni TOP, ni OUTPUT : le service ajoute
 *     LE SIEN pour capturer chaque ligne changée (avant / après).
 *
 * Seconde barrière : le compte d'écriture n'a INSERT/UPDATE/DELETE que sur ces
 * tables, et aucun droit sur la structure.
 */
class WriteGuard extends SqlChecks
{
    public const MAX_STATEMENTS = 10;

    /**
     * @param  string[]  $statements
     * @return array<int, array{kind: string, table: string, sql: string, rehearsal_sql: string}>
     *
     * @throws SqlRefused
     */
    public static function checkAll(array $statements, bool $seesPersonalData): array
    {
        if ($statements === []) {
            throw new SqlRefused('propose at least one statement');
        }
        if (count($statements) > self::MAX_STATEMENTS) {
            throw new SqlRefused('at most ' . self::MAX_STATEMENTS . ' statements per proposal');
        }

        $checked = [];
        foreach (array_values($statements) as $i => $sql) {
            try {
                $checked[] = self::check((string) $sql, $seesPersonalData);
            } catch (SqlRefused $e) {
                throw new SqlRefused('statement ' . ($i + 1) . ': ' . $e->getMessage());
            }
        }

        return $checked;
    }

    /** @throws SqlRefused */
    public static function check(string $sql, bool $seesPersonalData): array
    {
        $tokens = self::statementTokens($sql);
        $kind = $tokens[0]['upper'];
        if (! in_array($kind, ['INSERT', 'UPDATE', 'DELETE'], true)) {
            throw new SqlRefused('only INSERT, UPDATE and DELETE may be proposed');
        }

        self::refuseForbiddenWords($tokens, ['WITH', 'OUTPUT', 'TOP', 'OPTION']);
        self::refuseThreePartNames($tokens);
        self::refuseOtherSchemas($tokens, []);
        self::refuseTablesOutsideAllowlist($tokens);
        $depths = self::depths($tokens);

        $dml = 0;
        $sets = [];
        $where = false;
        foreach ($tokens as $i => $token) {
            if ($token['type'] !== SqlLexer::WORD) {
                continue;
            }
            if (in_array($token['upper'], ['INSERT', 'UPDATE', 'DELETE'], true)) {
                $dml++;
            }
            if ($token['upper'] === 'SET') {
                $sets[] = $i;
            }
            if ($token['upper'] === 'INTO' && ! ($kind === 'INSERT' && $i === 1)) {
                throw new SqlRefused('INTO is only allowed as INSERT INTO');
            }
            if ($token['upper'] === 'WHERE' && $depths[$i] === 0) {
                $where = true;
            }
        }
        if ($dml !== 1) {
            throw new SqlRefused('one INSERT, UPDATE or DELETE per statement');
        }
        if (count($sets) !== ($kind === 'UPDATE' ? 1 : 0)) {
            throw new SqlRefused($kind === 'UPDATE' ? 'an UPDATE has exactly one SET' : 'SET is only allowed in an UPDATE');
        }
        if ($kind !== 'INSERT' && ! $where) {
            throw new SqlRefused("{$kind} without WHERE is not allowed");
        }

        $names = self::names($tokens);
        self::refuseBlockedAndSecret($names);
        if (ReadGuard::usesTelescope($names)) {
            throw new SqlRefused('the Telescope tables may not be used in a change');
        }
        if (! $seesPersonalData) {
            self::refusePersonal($tokens, $names);
        }

        $targetAt = 1 + (in_array($tokens[1]['upper'] ?? '', ['INTO', 'FROM'], true) && $kind !== 'UPDATE' ? 1 : 0);
        [$schema, $target, $afterTarget] = self::objectName($tokens, $targetAt);
        if ($target === null) {
            throw new SqlRefused("could not find the table changed by the {$kind}");
        }
        if ($schema === null && $kind !== 'INSERT') {
            [$schema, $target] = self::resolveAlias($tokens, $depths, $target);
        }
        if ($schema !== null && $schema !== DataMap::SCHEMA) {
            throw new SqlRefused('only the ' . DataMap::SCHEMA . ' schema may be changed');
        }
        if (! in_array($target, DataMap::WRITABLE_TABLES, true)) {
            throw new SqlRefused("table {$target} may not be changed through Claude (allowed: "
                . implode(', ', DataMap::WRITABLE_TABLES) . ')');
        }

        return [
            'kind' => strtolower($kind),
            'table' => $target,
            'sql' => $sql,
            'rehearsal_sql' => self::withOutput($sql, $kind, $tokens, $depths, $afterTarget, $sets[0] ?? null),
        ];
    }

    /**
     * Le nom d'objet qui commence en $i : « t », « schema.t », « [t] ».
     *
     * @return array{0: ?string, 1: ?string, 2: int} schéma, table (minuscules), indice du jeton suivant
     */
    private static function objectName(array $tokens, int $i): array
    {
        if (! isset($tokens[$i]) || ! SqlLexer::isName($tokens[$i]) || self::isKeyword($tokens[$i])) {
            return [null, null, $i];
        }
        if (($tokens[$i + 1]['value'] ?? '') === '.' && isset($tokens[$i + 2]) && SqlLexer::isName($tokens[$i + 2])) {
            return [strtolower($tokens[$i]['value']), strtolower($tokens[$i + 2]['value']), $i + 3];
        }

        return [null, strtolower($tokens[$i]['value']), $i + 1];
    }

    /** « UPDATE p … FROM purchases p » : p désigne purchases. Sans alias trouvé, le nom est la table. */
    private static function resolveAlias(array $tokens, array $depths, string $name): array
    {
        foreach ($tokens as $i => $token) {
            if ($depths[$i] !== 0 || ! in_array($token['upper'], ['FROM', 'JOIN', ','], true)) {
                continue;
            }
            [$schema, $table, $next] = self::objectName($tokens, $i + 1);
            if ($table === null) {
                continue;
            }
            if (($tokens[$next]['upper'] ?? '') === 'AS') {
                $next++;
            }
            if (isset($tokens[$next]) && SqlLexer::isName($tokens[$next]) && ! self::isKeyword($tokens[$next])
                && strtolower($tokens[$next]['value']) === $name) {
                return [$schema, $table];
            }
        }

        return [null, $name];
    }

    /**
     * Ajoute OUTPUT au bon endroit (syntaxe T-SQL) :
     *   INSERT INTO t (…) OUTPUT inserted.* VALUES|SELECT …
     *   DELETE [FROM] t OUTPUT deleted.* [FROM …] WHERE …
     *   UPDATE t SET … OUTPUT deleted.*, inserted.* [FROM …] WHERE …
     */
    private static function withOutput(string $sql, string $kind, array $tokens, array $depths, int $afterTarget, ?int $setAt): string
    {
        if ($kind === 'INSERT') {
            $at = null;
            for ($i = $afterTarget; isset($tokens[$i]); $i++) {
                if ($depths[$i] === 0 && in_array($tokens[$i]['upper'], ['VALUES', 'SELECT', 'DEFAULT'], true)) {
                    $at = $i;
                    break;
                }
            }
            $clause = 'OUTPUT inserted.* ';
        } elseif ($kind === 'DELETE') {
            $at = isset($tokens[$afterTarget]) ? $afterTarget : null;
            $clause = 'OUTPUT deleted.* ';
        } else {
            $at = null;
            for ($i = $setAt + 1; isset($tokens[$i]); $i++) {
                if ($depths[$i] === 0 && in_array($tokens[$i]['upper'], ['FROM', 'WHERE'], true)) {
                    $at = $i;
                    break;
                }
            }
            $clause = 'OUTPUT deleted.*, inserted.* ';
        }

        if ($at === null) {
            throw new SqlRefused('could not place the OUTPUT clause; write the statement in its plain form');
        }
        $offset = $tokens[$at]['offset'];

        return substr($sql, 0, $offset) . $clause . substr($sql, $offset);
    }

    private static function isKeyword(array $token): bool
    {
        return $token['type'] === SqlLexer::WORD && in_array($token['upper'], [
            'SET', 'WHERE', 'FROM', 'JOIN', 'INNER', 'LEFT', 'RIGHT', 'FULL', 'CROSS', 'OUTER', 'ON', 'AS',
            'VALUES', 'SELECT', 'DEFAULT', 'APPLY', 'GROUP', 'ORDER', 'UNION', 'EXCEPT', 'INTERSECT',
        ], true);
    }
}
