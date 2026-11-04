<?php

namespace App\Http\Middleware\Mcp;

use Closure;
use Illuminate\Http\Request;

/**
 * L'interrupteur général du serveur MCP (MCP_ENABLED). Éteint, /mcp, les
 * métadonnées OAuth et l'enregistrement de clients répondent 404 : rien ne
 * signale qu'un serveur MCP existe.
 */
class EnsureMcpEnabled
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(config('mcp.enabled'), 404);

        return $next($request);
    }
}
