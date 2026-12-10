<?php

namespace App\Services\Mcp\Sql;

use App\Support\McpAccess;

/**
 * ============================================================================
 *  UNE LECTURE, ET RIEN D'AUTRE (outil run_select)
 * ============================================================================
 *
 * Exactement une instruction, qui commence par SELECT ou WITH, sans rien qui
 * écrive, exécute, sorte de la base ou pose un verrou fort. Tables bloquées et
 * colonnes secrètes refusées à tous ; colonnes personnelles refusées sans
 * MCP DONNEES PERSONNELLES (et SELECT * sur ces tables, qui les ramènerait).
 *
 * Tables Telescope : seulement avec MCP TELESCOPE (développeurs), contenu
 * compris ; telescope_entries pèse ~500 Go, d'où un filtre sur created_at
 * obligatoire (borne basse) pour ne jamais la balayer.
 *
 * Seconde barrière : le compte de lecture n'a de toute façon aucun droit
 * d'écriture, et les colonnes personnelles lui sont refusées par DENY.
 */
class ReadGuard extends SqlChecks
{
    /** @throws SqlRefused */
    public static function check(string $sql, bool $seesPersonalData, bool $seesTelescope = false): string
    {
        $tokens = self::statementTokens($sql);

        $first = $tokens[0]['upper'];
        if (! in_array($first, ['SELECT', 'WITH', '('], true)) {
            throw new SqlRefused('only SELECT queries are allowed (start with SELECT or WITH)');
        }

        self::refuseForbiddenWords($tokens, ['INSERT', 'UPDATE', 'DELETE', 'INTO', 'SET', 'OUTPUT']);
        self::refuseThreePartNames($tokens);
        self::refuseOtherSchemas($tokens, ['sys', 'information_schema', 'dbo']);
        self::refuseTablesOutsideAllowlist($tokens);

        $names = self::names($tokens);
        self::refuseBlockedAndSecret($names);
        self::checkTelescope($tokens, $names, $seesTelescope);
        if (! $seesPersonalData) {
            self::refusePersonal($tokens, $names);
        }

        return $sql;
    }

    public static function usesTelescope(array $names): bool
    {
        foreach (DataMap::TELESCOPE_TABLES as $table) {
            if (isset($names[$table])) {
                return true;
            }
        }

        return false;
    }

    /** La requête lit-elle une table Telescope ? (pour masquer les secrets du résultat) */
    public static function readsTelescope(string $sql): bool
    {
        return self::usesTelescope(self::names(SqlLexer::tokenize($sql)));
    }

    private static function checkTelescope(array $tokens, array $names, bool $seesTelescope): void
    {
        if (! self::usesTelescope($names)) {
            return;
        }
        if (! $seesTelescope) {
            throw new SqlRefused('the Telescope tables need the ' . McpAccess::TELESCOPE . ' permission (developers only)');
        }
        if (! isset($names['telescope_entries']) && ! isset($names['telescope_entries_tags'])) {
            return;
        }

        // Une borne basse sur created_at : created_at >= …, > …, = …, BETWEEN … (ou … <= created_at).
        foreach ($tokens as $i => $token) {
            if (! SqlLexer::isName($token) || strtolower($token['value']) !== 'created_at') {
                continue;
            }
            $next = $tokens[$i + 1]['upper'] ?? '';
            $start = $i;
            while ($start >= 2 && $tokens[$start - 1]['value'] === '.' && SqlLexer::isName($tokens[$start - 2])) {
                $start -= 2; // e.created_at, setbc_ci.telescope_entries.created_at
            }
            $previous = $tokens[$start - 1]['value'] ?? '';
            if (in_array($next, ['>', '>=', '=', 'BETWEEN', '!<'], true) || in_array($previous, ['<', '<='], true)) {
                return;
            }
        }

        throw new SqlRefused('telescope_entries is about 500 GB: filter on created_at with a lower bound '
            . "(e.g. WHERE e.created_at >= '2026-11-04 08:00'), and keep the window short");
    }
}
