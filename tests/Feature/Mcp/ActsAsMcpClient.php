<?php

namespace Tests\Feature\Mcp;

use App\Models\McpClient;
use App\Models\User;
use App\Support\McpAccess;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Token;
use Tests\Support\GrantsPermissions;

/**
 * Ce qu'il faut pour appeler /mcp dans un test : un client OAuth MCP, un
 * utilisateur porteur des permissions voulues, et un jeton Passport attaché.
 *
 * ⚠️ On n'utilise PAS Passport::actingAs : il pose un jeton simulé (Mockery)
 * sans client ni date, alors que McpAuthenticate vérifie justement ces deux-là.
 * On pose ici un vrai modèle Token, non enregistré, réglable champ par champ.
 */
trait ActsAsMcpClient
{
    use GrantsPermissions;

    protected function enableMcp(): void
    {
        config(['mcp.enabled' => true, 'mcp.base_url' => 'https://setbc.test']);
    }

    protected function mcpClient(string $redirect = 'https://claude.ai/api/mcp/auth_callback'): string
    {
        $client = app(ClientRepository::class)->create(null, 'Claude', $redirect, null, false, false, false);
        McpClient::create(['oauth_client_id' => (string) $client->getKey(), 'client_name' => 'Claude', 'approved_at' => now()]);

        return (string) $client->getKey();
    }

    /** Pentest V5 : un client enregistré par /oauth/register attend cette approbation. */
    protected function approveMcpClient(string $clientId): void
    {
        McpClient::where('oauth_client_id', $clientId)->update(['approved_at' => now()]);
    }

    /** Un utilisateur porteur de ces permissions MCP (MCP ACCES par défaut). */
    protected function mcpUser(array $permissions = [McpAccess::ACCESS]): User
    {
        $user = $this->userWithRole('MCP TEST ' . uniqid());
        foreach ($permissions as $permission) {
            $this->grantPermission($user, $permission);
        }

        return $user;
    }

    protected function actingAsMcp(User $user, ?string $clientId, array $scopes = ['mcp'], $createdAt = null): User
    {
        $token = new Token();
        $token->forceFill([
            'id' => 'test-token-' . uniqid(),
            'client_id' => $clientId,
            'user_id' => (string) $user->getKey(),
            'scopes' => $scopes,
            'revoked' => false,
        ]);
        $token->created_at = $createdAt ?? now();

        $user->withAccessToken($token);
        Auth::guard('api')->setUser($user);

        return $user;
    }

    protected function rpc(string $method, array $params = [], $id = 1): array
    {
        $message = ['jsonrpc' => '2.0', 'method' => $method, 'params' => $params];
        if ($id !== null) {
            $message['id'] = $id;
        }

        return $message;
    }
}
