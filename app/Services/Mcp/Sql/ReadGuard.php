<?php

namespace App\Services\Mcp\Sql;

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
 * Seconde barrière : le compte de lecture n'a de toute façon aucun droit
 * d'écriture, et les colonnes personnelles lui sont refusées par DENY.
 */
class ReadGuard extends SqlChecks
{
    /** @throws SqlRefused */
    public static function check(string $sql, bool $seesPersonalData): string
    {
        $tokens = self::statementTokens($sql);

        $first = $tokens[0]['upper'];
        if (! in_array($first, ['SELECT', 'WITH', '('], true)) {
            throw new SqlRefused('only SELECT queries are allowed (start with SELECT or WITH)');
        }

        self::refuseForbiddenWords($tokens, ['INSERT', 'UPDATE', 'DELETE', 'INTO', 'SET', 'OUTPUT']);
        self::refuseThreePartNames($tokens);
        self::refuseOtherSchemas($tokens, ['sys', 'information_schema', 'dbo']);

        $names = self::names($tokens);
        self::refuseBlockedAndSecret($names);
        if (! $seesPersonalData) {
            self::refusePersonal($tokens, $names);
        }

        return $sql;
    }
}
