<?php

namespace Tests\Feature\Mcp;

use App\Http\Livewire\Mcp\Connections;
use App\Models\McpClient;
use App\Support\McpAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Pentest Panelys 09/12/2026, V5 : un client MCP enregistré par /oauth/register
 * reste en attente tant qu'un porteur de MCP JOURNAL ne l'a pas approuvé.
 */
class McpClientApprovalTest extends TestCase
{
    use DatabaseTransactions;
    use ActsAsMcpClient;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableMcp();
    }

    private function register(): string
    {
        return $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REDIRECT]])
            ->assertStatus(201)
            ->json('client_id');
    }

    private function authorizeQuery(string $clientId): array
    {
        return [
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT,
            'response_type' => 'code',
            'scope' => 'mcp',
            'state' => Str::random(16),
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', 'verifier', true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ];
    }

    public function test_un_client_enregistre_est_en_attente()
    {
        $clientId = $this->register();

        $this->assertNull(McpClient::where('oauth_client_id', $clientId)->value('approved_at'));
    }

    public function test_un_client_en_attente_n_obtient_pas_l_ecran_de_consentement()
    {
        $clientId = $this->register();
        $this->actingAs($this->mcpUser(), 'web');

        $this->get('/oauth/authorize?' . http_build_query($this->authorizeQuery($clientId)))
            ->assertStatus(403)
            ->assertSee("en attente d'approbation", false)
            ->assertDontSee('Autoriser');
        $this->assertNull(session('authRequest'));
        $this->assertDatabaseHas('mcp_logs', ['event' => 'oauth.pending', 'oauth_client_id' => $clientId]);
    }

    public function test_un_client_en_attente_n_obtient_aucun_jeton()
    {
        $clientId = $this->register();

        foreach (['authorization_code', 'refresh_token'] as $grant) {
            $this->post('/oauth/token', ['grant_type' => $grant, 'client_id' => $clientId, 'code' => 'x', 'refresh_token' => 'x'])
                ->assertStatus(400)
                ->assertJsonPath('error', 'invalid_client');
        }
    }

    public function test_un_jeton_d_un_client_non_approuve_n_ouvre_pas_mcp()
    {
        $clientId = $this->mcpClient();
        McpClient::where('oauth_client_id', $clientId)->update(['approved_at' => null]);
        $this->actingAsMcp($this->mcpUser(), $clientId);

        $this->postJson('/mcp', $this->rpc('ping'))->assertStatus(401);
    }

    public function test_un_client_approuve_obtient_l_ecran_de_consentement()
    {
        $clientId = $this->register();
        $admin = $this->mcpUser([McpAccess::ACCESS, McpAccess::JOURNAL]);
        $this->actingAs($admin, 'web');

        Livewire::test(Connections::class)->call('approve', $clientId);

        $client = McpClient::where('oauth_client_id', $clientId)->first();
        $this->assertNotNull($client->approved_at);
        $this->assertSame(strtolower((string) $admin->getKey()), strtolower($client->approved_by));
        $this->assertDatabaseHas('mcp_logs', ['event' => 'client.approve', 'oauth_client_id' => $clientId]);

        $this->get('/oauth/authorize?' . http_build_query($this->authorizeQuery($clientId)))
            ->assertOk()
            ->assertSee('Autoriser');
    }

    public function test_seul_mcp_journal_approuve_ou_refuse()
    {
        $clientId = $this->register();
        $this->actingAs($this->mcpUser([McpAccess::ACCESS]), 'web');

        Livewire::test(Connections::class)->call('approve', $clientId)->assertForbidden();
        Livewire::test(Connections::class)->call('reject', $clientId)->assertForbidden();

        $this->assertNull(McpClient::where('oauth_client_id', $clientId)->value('approved_at'));
        $this->assertTrue(McpClient::isMcpClient($clientId));
    }

    public function test_refuser_supprime_le_client_et_revoque_le_client_oauth()
    {
        $clientId = $this->register();
        $this->actingAs($this->mcpUser([McpAccess::ACCESS, McpAccess::JOURNAL]), 'web');

        Livewire::test(Connections::class)
            ->assertSee('Clients en attente')
            ->call('reject', $clientId);

        $this->assertFalse(McpClient::isMcpClient($clientId));
        $this->assertTrue((bool) DB::table('oauth_clients')->where('id', $clientId)->value('revoked'));
        $this->assertDatabaseHas('mcp_logs', ['event' => 'client.reject', 'oauth_client_id' => $clientId]);
    }

    public function test_refuser_un_client_deja_approuve_reste_refuse()
    {
        $clientId = $this->register();
        $this->approveMcpClient($clientId);
        $this->actingAs($this->mcpUser([McpAccess::ACCESS, McpAccess::JOURNAL]), 'web');

        Livewire::test(Connections::class)->call('reject', $clientId)->assertStatus(422);

        $this->assertTrue(McpClient::isMcpClient($clientId));
    }

    /**
     * Vérification du 11/12/2026 : un client approuvé d'office par la migration
     * (« Pentest Panelys ») ne pouvait être ni refusé ni supprimé ; « Retirer »
     * laissait le client approuvé, prêt pour un nouveau lien de consentement.
     */
    public function test_supprimer_un_client_approuve_coupe_tout_et_ferme_l_autorisation()
    {
        $clientId = $this->register();
        $this->approveMcpClient($clientId);
        $user = $this->mcpUser([McpAccess::ACCESS, McpAccess::JOURNAL]);

        $tokenId = 'tok-' . Str::random(20);
        DB::table('oauth_access_tokens')->insert([
            'id' => $tokenId, 'user_id' => (string) $user->getKey(), 'client_id' => $clientId,
            'name' => null, 'scopes' => '["mcp"]', 'revoked' => false,
            'created_at' => now(), 'updated_at' => now(), 'expires_at' => now()->addHour(),
        ]);
        DB::table('oauth_refresh_tokens')->insert([
            'id' => 'ref-' . Str::random(20), 'access_token_id' => $tokenId, 'revoked' => false, 'expires_at' => now()->addDays(30),
        ]);

        $this->actingAs($user, 'web');

        Livewire::test(Connections::class)
            ->assertSee('Clients approuvés')
            ->call('remove', $clientId)
            ->assertOk();

        $this->assertFalse(McpClient::isMcpClient($clientId));
        $this->assertTrue((bool) DB::table('oauth_clients')->where('id', $clientId)->value('revoked'));
        $this->assertTrue((bool) DB::table('oauth_access_tokens')->where('id', $tokenId)->value('revoked'));
        $this->assertTrue((bool) DB::table('oauth_refresh_tokens')->where('access_token_id', $tokenId)->value('revoked'));
        $this->assertDatabaseHas('mcp_logs', ['event' => 'client.remove', 'oauth_client_id' => $clientId]);

        // Un nouveau lien de consentement n'aboutit plus.
        $this->get('/oauth/authorize?' . http_build_query($this->authorizeQuery($clientId)))
            ->assertStatus(400);
    }

    public function test_supprimer_un_client_approuve_est_reserve_a_mcp_journal()
    {
        $clientId = $this->register();
        $this->approveMcpClient($clientId);
        $this->actingAs($this->mcpUser([McpAccess::ACCESS]), 'web');

        Livewire::test(Connections::class)
            ->assertDontSee('Clients approuvés')
            ->call('remove', $clientId)
            ->assertForbidden();

        $this->assertTrue(McpClient::isMcpClient($clientId));
    }

    public function test_supprimer_un_client_en_attente_passe_par_refuser()
    {
        $clientId = $this->register();
        $this->actingAs($this->mcpUser([McpAccess::ACCESS, McpAccess::JOURNAL]), 'web');

        Livewire::test(Connections::class)->call('remove', $clientId)->assertStatus(422);

        $this->assertTrue(McpClient::isMcpClient($clientId));
    }

    public function test_la_liste_d_attente_n_est_pas_montree_sans_mcp_journal()
    {
        $this->register();
        $this->actingAs($this->mcpUser([McpAccess::ACCESS]), 'web');

        Livewire::test(Connections::class)->assertDontSee('Clients en attente');
    }
}
