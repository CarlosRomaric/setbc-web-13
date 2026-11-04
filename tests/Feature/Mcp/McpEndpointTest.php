<?php

namespace Tests\Feature\Mcp;

use App\Models\McpLog;
use App\Services\Mcp\McpLogger;
use App\Support\McpAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use RuntimeException;
use Tests\TestCase;

/**
 * POST /mcp : qui passe, qui est refusé, ce que répond le protocole, et que
 * chaque appel — refus compris — laisse sa ligne dans le journal.
 */
class McpEndpointTest extends TestCase
{
    use DatabaseTransactions;
    use ActsAsMcpClient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableMcp();
    }

    public function test_sans_jeton_401_avec_l_adresse_des_metadonnees_et_journalise()
    {
        $response = $this->postJson('/mcp', $this->rpc('initialize'));

        $response->assertStatus(401);
        $this->assertStringContainsString(
            'resource_metadata="https://setbc.test/.well-known/oauth-protected-resource/mcp"',
            $response->headers->get('WWW-Authenticate')
        );
        $this->assertDatabaseHas('mcp_logs', ['event' => 'auth.refused', 'http_status' => 401, 'user_id' => null]);
    }

    public function test_un_jeton_de_l_application_mobile_n_ouvre_pas_mcp()
    {
        // Jeton « * » d'un client qui n'est pas MCP : Passport dirait qu'il peut tout.
        $this->actingAsMcp($this->mcpUser(), 'client-mobile', ['*']);

        $this->postJson('/mcp', $this->rpc('initialize'))->assertStatus(401);
    }

    public function test_un_jeton_mcp_sans_le_scope_mcp_est_refuse()
    {
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient(), ['*']);

        $this->postJson('/mcp', $this->rpc('initialize'))
            ->assertStatus(401)
            ->assertJson(['error' => 'insufficient_scope']);
    }

    public function test_un_jeton_de_plus_d_une_heure_est_refuse()
    {
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient(), ['mcp'], now()->subMinutes(61));

        $this->postJson('/mcp', $this->rpc('initialize'))
            ->assertStatus(401)
            ->assertJson(['error' => 'invalid_token']);
    }

    public function test_sans_la_permission_mcp_acces_403_et_journalise_avec_l_utilisateur()
    {
        $user = $this->mcpUser([]);
        $this->actingAsMcp($user, $this->mcpClient());

        $this->postJson('/mcp', $this->rpc('initialize'))->assertStatus(403);

        $this->assertDatabaseHas('mcp_logs', [
            'event' => 'auth.refused',
            'http_status' => 403,
            'user_id' => (string) $user->getKey(),
        ]);
    }

    public function test_initialize_rend_la_version_demandee_si_connue_sinon_la_notre()
    {
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $this->postJson('/mcp', $this->rpc('initialize', ['protocolVersion' => '2025-03-26']))
            ->assertOk()
            ->assertJsonPath('result.protocolVersion', '2025-03-26')
            ->assertJsonPath('result.serverInfo.name', 'setbc')
            ->assertJsonPath('result.capabilities.tools.listChanged', false);

        $this->postJson('/mcp', $this->rpc('initialize', ['protocolVersion' => '1999-01-01']))
            ->assertJsonPath('result.protocolVersion', config('mcp.protocol_versions')[0]);
    }

    public function test_tools_list_ne_montre_que_les_outils_permis()
    {
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $tools = $this->postJson('/mcp', $this->rpc('tools/list'))->assertOk()->json('result.tools');

        $this->assertSame(['setbc_guide', 'run_select', 'redis_inspect'], array_column($tools, 'name'));
    }

    public function test_setbc_guide_rend_le_guide_et_le_journal_garde_demande_et_reponse()
    {
        $user = $this->mcpUser();
        $client = $this->mcpClient();
        $this->actingAsMcp($user, $client);

        $response = $this->postJson('/mcp', $this->rpc('tools/call', ['name' => 'setbc_guide', 'arguments' => []], 7));

        $response->assertOk()->assertJsonPath('result.isError', false);
        $this->assertStringContainsString('Guide métier SETBC', $response->json('result.content.0.text'));

        $log = McpLog::where('tool', 'setbc_guide')->latest('id')->first();
        $this->assertSame('rpc', $log->event);
        $this->assertSame('tools/call', $log->jsonrpc_method);
        $this->assertSame((string) $user->getKey(), $log->user_id);
        $this->assertSame($client, $log->oauth_client_id);
        $this->assertSame(200, $log->http_status);
        $this->assertFalse($log->is_error);
        $this->assertStringContainsString('"name":"setbc_guide"', $log->request);
        // La réponse est gardée EN ENTIER.
        $this->assertSame($response->getContent(), $log->response);
    }

    public function test_un_outil_inconnu_ou_non_permis_repond_pareil()
    {
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $this->postJson('/mcp', $this->rpc('tools/call', ['name' => 'propose_write', 'arguments' => []]))
            ->assertOk()
            ->assertJsonPath('error.code', -32602)
            ->assertJsonPath('error.message', 'Unknown tool: propose_write');
    }

    public function test_methode_inconnue_notification_et_lot()
    {
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $this->postJson('/mcp', $this->rpc('resources/list'))->assertJsonPath('error.code', -32601);
        $this->postJson('/mcp', $this->rpc('notifications/initialized', [], null))->assertStatus(202);
        $this->postJson('/mcp', [$this->rpc('ping'), $this->rpc('ping', [], 2)])
            ->assertStatus(400)
            ->assertJsonPath('error.code', -32600);
    }

    public function test_un_navigateur_est_refuse()
    {
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $this->postJson('/mcp', $this->rpc('ping'), ['Origin' => 'https://evil.example'])->assertStatus(403);
    }

    public function test_une_version_de_protocole_inconnue_en_en_tete_est_refusee()
    {
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $this->postJson('/mcp', $this->rpc('ping'), ['MCP-Protocol-Version' => '1999-01-01'])->assertStatus(400);
        $this->postJson('/mcp', $this->rpc('ping'), ['MCP-Protocol-Version' => '2025-06-18'])->assertOk();
    }

    public function test_serveur_eteint_404_partout()
    {
        config(['mcp.enabled' => false]);
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $this->postJson('/mcp', $this->rpc('ping'))->assertNotFound();
        $this->getJson('/.well-known/oauth-protected-resource')->assertNotFound();
        $this->postJson('/oauth/register', [])->assertNotFound();
    }

    public function test_pas_de_reponse_si_le_journal_ne_peut_pas_etre_ecrit()
    {
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());
        $this->mock(McpLogger::class, function ($mock) {
            $mock->shouldReceive('encode')->andReturn('x');
            $mock->shouldReceive('record')->andThrow(new RuntimeException('base indisponible'));
        });

        $response = $this->postJson('/mcp', $this->rpc('tools/call', ['name' => 'setbc_guide', 'arguments' => []]));

        $response->assertStatus(503);
        $this->assertStringNotContainsString('Guide métier', $response->getContent());
    }

    public function test_get_sur_mcp_405()
    {
        $this->get('/mcp')->assertStatus(405)->assertHeader('Allow', 'POST');
    }

    public function test_les_permissions_mcp_sont_cinq()
    {
        $this->assertCount(5, McpAccess::ALL);
    }
}
