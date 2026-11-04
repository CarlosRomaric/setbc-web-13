<?php

namespace App\Services\Mcp;

use App\Models\McpLog;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * ============================================================================
 *  ÉCRIRE UNE LIGNE DU JOURNAL MCP
 * ============================================================================
 *
 * Un seul point d'écriture pour /mcp, l'enregistrement OAuth, l'autorisation,
 * l'émission de jetons et les confirmations du back-office. Il fixe deux règles :
 *
 * 1. LES SECRETS OAUTH NE SONT JAMAIS ÉCRITS. Pour les événements OAuth,
 *    access_token, refresh_token, code, code_verifier, client_secret… sont
 *    remplacés par « [masqué] » où qu'ils soient. Le journal est lu par des
 *    humains ; un jeton qui y traînerait vaudrait une connexion volée.
 *    ⚠️ Pas pour /mcp : là, « code » est le code d'erreur JSON-RPC ou la colonne
 *    sealeds.code d'un résultat — le masquer rendrait le journal faux. Le corps
 *    d'un appel /mcp ne porte aucun secret (le jeton est dans l'en-tête, jamais
 *    journalisé).
 *
 * 2. TOUT LE RESTE EST GARDÉ EN ENTIER, données personnelles comprises — choix
 *    du propriétaire (04/11/2026). Pas de troncature : le journal doit pouvoir
 *    montrer exactement ce que Claude a reçu.
 *
 * Une écriture qui échoue LÈVE une exception. C'est voulu : l'appelant décide
 * (pour /mcp, on refuse de rendre une réponse qui n'a pas été journalisée).
 */
class McpLogger
{
    public const MASK = '[masqué]';

    /** Clés dont la valeur ne doit jamais être écrite, à toute profondeur. */
    private const SECRET_KEYS = [
        'access_token',
        'refresh_token',
        'id_token',
        'code',
        'code_verifier',
        'client_secret',
        'password',
        'authorization',
        'auth_token',
        '_token',
    ];

    public function record(Request $request, string $event, array $fields = []): McpLog
    {
        return McpLog::create(array_merge([
            'created_at' => now(),
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 297),
            'event' => $event,
        ], $fields));
    }

    /**
     * Encode une valeur pour le journal (secrets OAuth masqués si demandé). Une
     * chaîne qui n'est pas du JSON est gardée telle quelle (un corps de requête
     * invalide est justement ce qu'on veut pouvoir relire).
     */
    public function encode($payload, bool $maskOAuthSecrets = false): ?string
    {
        if ($payload === null || $payload === '') {
            return null;
        }

        if (is_string($payload)) {
            $decoded = json_decode($payload, true);
            if (! is_array($decoded)) {
                return $payload;
            }
            if (! $maskOAuthSecrets) {
                return $payload;
            }
            $payload = $decoded;
        }

        return json_encode(
            $maskOAuthSecrets ? $this->mask($payload) : $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR
        );
    }

    public function mask($value)
    {
        if (! is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $item) {
            if (is_string($key) && in_array(strtolower($key), self::SECRET_KEYS, true)) {
                $value[$key] = self::MASK;
            } else {
                $value[$key] = $this->mask($item);
            }
        }

        return $value;
    }
}
