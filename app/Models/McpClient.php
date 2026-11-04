<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model as Eloquent;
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
}
