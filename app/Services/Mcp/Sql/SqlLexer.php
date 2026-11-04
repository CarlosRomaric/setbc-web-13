<?php

namespace App\Services\Mcp\Sql;

/**
 * ============================================================================
 *  DÉCOUPER UNE REQUÊTE T-SQL EN JETONS (SANS L'INTERPRÉTER)
 * ============================================================================
 *
 * PHP n'a pas d'analyseur T-SQL fiable (le serveur du Mac mini utilisait
 * sqlglot, en Python). Les contrôles du serveur MCP sont donc LEXICAUX : on
 * découpe la requête en mots, identifiants, chaînes et symboles, puis on
 * raisonne sur les mots — jamais sur le texte brut, où un « DELETE » caché dans
 * une chaîne ou un commentaire fausserait tout.
 *
 * Ce découpage n'est que la SECONDE barrière. La première est dans SQL Server :
 * les comptes du serveur MCP n'ont que les droits nécessaires (voir
 * database/sql/mcp_logins.sql). Ici, dans le doute, on refuse.
 *
 * Gérés : commentaires -- et /* *\/ (imbriqués, comme en T-SQL), chaînes '…'
 * et N'…' ('' échappe l'apostrophe), identifiants [ … ] (]] échappe) et " … ".
 * Une chaîne, un identifiant ou un commentaire non fermé est refusé.
 */
class SqlLexer
{
    public const WORD = 'word';         // mot nu : mot-clé ou identifiant (SELECT, purchases, @var)
    public const QUOTED = 'quoted';     // identifiant entre [ ] ou " "
    public const STRING = 'string';     // littéral '…' ou N'…'
    public const NUMBER = 'number';
    public const SYMBOL = 'symbol';     // ( ) , . ; * = < > + - / % …

    /**
     * @return array<int, array{type: string, value: string, upper: string, offset: int}>
     *         value = texte du jeton (sans les délimiteurs pour QUOTED) ; offset = position
     *         dans la requête d'origine, pour y insérer du texte (OUTPUT).
     *
     * @throws SqlRefused
     */
    public static function tokenize(string $sql): array
    {
        $tokens = [];
        $length = strlen($sql);
        $i = 0;

        while ($i < $length) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if (ctype_space($char)) {
                $i++;
                continue;
            }

            // -- commentaire jusqu'à la fin de la ligne
            if ($char === '-' && $next === '-') {
                $end = strpos($sql, "\n", $i);
                $i = $end === false ? $length : $end + 1;
                continue;
            }

            // /* commentaire */ — imbriqué en T-SQL : /* a /* b */ c */ est UN commentaire
            if ($char === '/' && $next === '*') {
                $depth = 0;
                while ($i < $length) {
                    if (substr($sql, $i, 2) === '/*') {
                        $depth++;
                        $i += 2;
                    } elseif (substr($sql, $i, 2) === '*/') {
                        $depth--;
                        $i += 2;
                        if ($depth === 0) {
                            break;
                        }
                    } else {
                        $i++;
                    }
                }
                if ($depth !== 0) {
                    throw new SqlRefused('unterminated /* comment');
                }
                continue;
            }

            // 'chaîne' ou N'chaîne'
            if ($char === "'" || (($char === 'N' || $char === 'n') && $next === "'")) {
                $start = $i;
                $i += $char === "'" ? 1 : 2;
                $value = '';
                while (true) {
                    if ($i >= $length) {
                        throw new SqlRefused('unterminated string literal');
                    }
                    if ($sql[$i] === "'") {
                        if ($i + 1 < $length && $sql[$i + 1] === "'") {
                            $value .= "'";
                            $i += 2;
                            continue;
                        }
                        $i++;
                        break;
                    }
                    $value .= $sql[$i++];
                }
                $tokens[] = self::token(self::STRING, $value, $start);
                continue;
            }

            // [identifiant] ou "identifiant"
            if ($char === '[' || $char === '"') {
                $close = $char === '[' ? ']' : '"';
                $start = $i++;
                $value = '';
                while (true) {
                    if ($i >= $length) {
                        throw new SqlRefused('unterminated quoted identifier');
                    }
                    if ($sql[$i] === $close) {
                        if ($i + 1 < $length && $sql[$i + 1] === $close) {
                            $value .= $close;
                            $i += 2;
                            continue;
                        }
                        $i++;
                        break;
                    }
                    $value .= $sql[$i++];
                }
                $tokens[] = self::token(self::QUOTED, $value, $start);
                continue;
            }

            // nombre (dont 0x… binaire et 1.5e3)
            if (ctype_digit($char) || ($char === '.' && ctype_digit($next))) {
                $start = $i;
                if ($char === '0' && ($next === 'x' || $next === 'X')) {
                    $i += 2;
                    while ($i < $length && ctype_xdigit($sql[$i])) {
                        $i++;
                    }
                } else {
                    while ($i < $length && (ctype_digit($sql[$i]) || $sql[$i] === '.')) {
                        $i++;
                    }
                    if ($i < $length && ($sql[$i] === 'e' || $sql[$i] === 'E')) {
                        $i++;
                        if ($i < $length && ($sql[$i] === '+' || $sql[$i] === '-')) {
                            $i++;
                        }
                        while ($i < $length && ctype_digit($sql[$i])) {
                            $i++;
                        }
                    }
                }
                $tokens[] = self::token(self::NUMBER, substr($sql, $start, $i - $start), $start);
                continue;
            }

            // mot : lettre, _, @, # puis lettres, chiffres, _, @, #, $ (et l'UTF-8 au-delà de l'ASCII)
            if (self::startsWord($char)) {
                $start = $i;
                while ($i < $length && self::continuesWord($sql[$i])) {
                    $i++;
                }
                $tokens[] = self::token(self::WORD, substr($sql, $start, $i - $start), $start);
                continue;
            }

            // symboles, dont les doubles (<=, >=, <>, !=, ::)
            $two = substr($sql, $i, 2);
            if (in_array($two, ['<=', '>=', '<>', '!=', '!<', '!>', '::', '+=', '-=', '*=', '/=', '%=', '&=', '|=', '^='], true)) {
                $tokens[] = self::token(self::SYMBOL, $two, $i);
                $i += 2;
                continue;
            }
            if (strpos('(),.;*=<>+-/%&|^~!:', $char) !== false) {
                $tokens[] = self::token(self::SYMBOL, $char, $i++);
                continue;
            }

            throw new SqlRefused(sprintf('unexpected character "%s" at position %d', $char, $i));
        }

        return $tokens;
    }

    /** Un mot ou un identifiant entre crochets/guillemets : ce qui peut nommer une table ou une colonne. */
    public static function isName(array $token): bool
    {
        return $token['type'] === self::WORD || $token['type'] === self::QUOTED;
    }

    private static function token(string $type, string $value, int $offset): array
    {
        return ['type' => $type, 'value' => $value, 'upper' => strtoupper($value), 'offset' => $offset];
    }

    private static function startsWord(string $char): bool
    {
        return ctype_alpha($char) || $char === '_' || $char === '@' || $char === '#' || ord($char) >= 0x80;
    }

    private static function continuesWord(string $char): bool
    {
        return ctype_alnum($char) || $char === '_' || $char === '@' || $char === '#' || $char === '$' || ord($char) >= 0x80;
    }
}
