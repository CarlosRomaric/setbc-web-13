<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model as Eloquent;
use Illuminate\Support\Facades\Cache;
use Laravel\Passport\Client;

/**
 * Un client OAuth enregistré par Claude pour le serveur MCP.
 *
 * Voir la migration create_mcp_clients_table : c'est la liste qui distingue un
 * jeton MCP d'un jeton de l'application mobile.
 */
class McpClient extends Eloquent
{
    protected $guarded = [];

    protected $casts = [
        'last_authorized_at' => 'datetime',
    ];

    public function oauthClient()
    {
        return $this->belongsTo(Client::class, 'oauth_client_id');
    }

    public static function isMcpClient(?string $oauthClientId): bool
    {
        return $oauthClientId !== null && $oauthClientId !== ''
            && static::where('oauth_client_id', $oauthClientId)->exists();
    }

    /** Clé de cache de la liste des clients MCP (voir isCachedMcpClient). */
    public const CACHE_KEY = 'mcp:oauth-client-ids';

    /**
     * Même question qu'isMcpClient(), posée à CHAQUE appel de l'API mobile par
     * le middleware Authenticate (pentest V6) : on lit la liste depuis le cache
     * plutôt que d'ajouter une requête SQL par appel. Le cache est vidé à chaque
     * création ou suppression de client (booted), et expire de toute façon.
     *
     * Comparaison en minuscules : sur SQL Server, un client_id peut revenir en
     * MAJUSCULES (uniqueidentifier).
     */
    public static function isCachedMcpClient(?string $oauthClientId): bool
    {
        if ($oauthClientId === null || $oauthClientId === '') {
            return false;
        }

        $ids = Cache::remember(self::CACHE_KEY, 300, function () {
            return static::pluck('oauth_client_id')->map(function ($id) {
                return strtolower(trim((string) $id));
            })->all();
        });

        return in_array(strtolower(trim($oauthClientId)), $ids, true);
    }

    protected static function booted()
    {
        $flush = function () {
            Cache::forget(self::CACHE_KEY);
        };

        static::saved($flush);
        static::deleted($flush);
    }
}
