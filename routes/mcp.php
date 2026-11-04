<?php

use App\Http\Controllers\Mcp\ClientRegistrationController;
use App\Http\Controllers\Mcp\McpController;
use App\Http\Controllers\Mcp\OAuthMetadataController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Serveur MCP (Claude) — voir config/mcp.php
|--------------------------------------------------------------------------
|
| Hors des groupes « web » et « api » : pas de session ni de CSRF (les clients
| MCP n'en ont pas), pas du débit « api » (le nôtre est par utilisateur MCP), et
| sous la racine du site, parce que les adresses /.well-known/* sont fixées par
| les RFC.
|
| ⚠️ L'ORDRE DES MIDDLEWARES DE /mcp COMPTE : le journal passe EN PREMIER, pour
| garder aussi la trace des appels refusés.
*/

Route::middleware('mcp.enabled')->group(function () {
    Route::get('/.well-known/oauth-protected-resource', [OAuthMetadataController::class, 'protectedResource']);
    Route::get('/.well-known/oauth-protected-resource/mcp', [OAuthMetadataController::class, 'protectedResource']);
    Route::get('/.well-known/oauth-authorization-server', [OAuthMetadataController::class, 'authorizationServer']);

    Route::post('/oauth/register', [ClientRegistrationController::class, 'store'])
        ->middleware('throttle:mcp-register')
        ->name('mcp.oauth.register');

    Route::post('/mcp', [McpController::class, 'handle'])
        ->middleware(['mcp.log', 'mcp.auth', 'throttle:mcp'])
        ->name('mcp');

    Route::match(['get', 'delete'], '/mcp', [McpController::class, 'methodNotAllowed']);
});
