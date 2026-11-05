<?php

namespace App\Services\Mcp\Sql;

/**
 * Le contenu Telescope (requêtes, réponses, jobs, liaisons SQL) garde des
 * secrets que Telescope ne masque pas : jetons dans les réponses de connexion,
 * codes OTP, PIN… Ils seraient renvoyés à Claude puis gardés pour toujours dans
 * mcp_logs. On masque la VALEUR des clés sensibles, le reste du contenu (corps
 * de requête et de réponse compris) reste lisible.
 *
 * Défense de surface : une requête qui découpe le contenu (SUBSTRING…) peut
 * passer à côté. Réservé aux développeurs (MCP TELESCOPE).
 */
class SecretRedactor
{
    public const MASK = '[masqué]';

    public const KEYS = [
        'password', 'password_confirmation', 'new_password', 'old_password', 'current_password',
        'token', 'access_token', 'refresh_token', 'id_token', 'api_token', 'remember_token', '_token',
        'authorization', 'proxy-authorization', 'php-auth-pw', 'cookie', 'set-cookie', 'x-csrf-token', 'x-xsrf-token',
        'secret', 'client_secret', 'otp', 'code_otp', 'otp_code', 'pin', 'code_pin', 'pin_code',
    ];

    public static function rows(array $rows): array
    {
        foreach ($rows as $r => $row) {
            foreach ($row as $c => $cell) {
                if (is_string($cell) && $cell !== '') {
                    $rows[$r][$c] = self::text($cell);
                }
            }
        }

        return $rows;
    }

    public static function text(string $text): string
    {
        $keys = implode('|', array_map(function ($key) {
            return preg_quote($key, '/');
        }, self::KEYS));

        // "clé": "valeur" | "clé": ["v1", …] | "clé": 1234
        $text = (string) preg_replace(
            '/("(?:' . $keys . ')"\s*:\s*)("(?:[^"\\\\]|\\\\.)*"|\[[^\]]*\]|[^,}\]\s]+)/i',
            '$1"' . self::MASK . '"',
            $text
        );
        // la même chose dans du JSON échappé : \"clé\": \"valeur\"
        $text = (string) preg_replace(
            '/(\\\\"(?:' . $keys . ')\\\\"\s*:\s*)(\\\\".*?(?<!\\\\)\\\\"|[^,}\]\s\\\\]+)/i',
            '$1\\\\"' . self::MASK . '\\\\"',
            $text
        );

        // En-tête ou texte libre : Bearer xxx
        return (string) preg_replace('/\bBearer\s+[A-Za-z0-9\-_.~+\/=]{10,}/i', 'Bearer ' . self::MASK, $text);
    }
}
