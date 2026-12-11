<?php

namespace Tests\Feature\Security;

use App\Models\McpClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Tests\Feature\Mcp\ActsAsMcpClient;
use Tests\TestCase;

/**
 * Recette QA du commit 56f94dc9 : lecture du client_id comme league (corps,
 * sinon Basic) et /oauth/token réservé aux clients MCP. Cas complémentaires
 * à RecetteOAuthRoutesPassportTest.
 */
class RecetteOAuthLectureClientIdTest extends TestCase
{
    use DatabaseTransactions;
    use ActsAsMcpClient;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableMcp();
    }

    public function test_a1_refresh_hors_delai_en_basic_rend_invalid_grant()
    {
        [$tokens, $clientId] = $this->obtainTokens();
        McpClient::where('oauth_client_id', $clientId)->update(['last_authorized_at' => now()->subDays(31)]);

        $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']],
            ['Authorization' => 'Basic ' . base64_encode($clientId . ':')])
            ->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    }

    public function test_a1_refresh_hors_delai_en_json_et_basic_rend_invalid_grant()
    {
        [$tokens, $clientId] = $this->obtainTokens();
        McpClient::where('oauth_client_id', $clientId)->update(['last_authorized_at' => now()->subDays(31)]);

        $this->postJson('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']],
            ['Authorization' => 'Basic ' . base64_encode($clientId . ':')])
            ->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    }

    public function test_a1_client_id_vide_dans_le_corps_et_basic_hors_delai_refuse()
    {
        [$tokens, $clientId] = $this->obtainTokens();
        McpClient::where('oauth_client_id', $clientId)->update(['last_authorized_at' => now()->subDays(31)]);

        $response = $this->post('/oauth/token', [
            'grant_type' => 'refresh_token', 'client_id' => '', 'refresh_token' => $tokens['refresh_token'],
        ], ['Authorization' => 'Basic ' . base64_encode($clientId . ':')]);

        $this->assertSame(400, $response->getStatusCode(), $response->getContent());
    }

    public function test_a1_en_tete_basic_en_minuscules_hors_delai_ne_rend_pas_de_jeton()
    {
        [$tokens, $clientId] = $this->obtainTokens();
        McpClient::where('oauth_client_id', $clientId)->update(['last_authorized_at' => now()->subDays(31)]);

        $response = $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']],
            ['Authorization' => 'basic ' . base64_encode($clientId . ':')]);

        $this->assertNotSame(200, $response->getStatusCode(), $response->getContent());
    }

    public function test_refresh_legitime_en_basic_dans_le_delai_passe_et_ouvre_mcp()
    {
        [$tokens, $clientId] = $this->obtainTokens();

        $refreshed = $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token']],
            ['Authorization' => 'Basic ' . base64_encode($clientId . ':')])
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->postJson('/mcp', $this->rpc('ping'), ['Authorization' => 'Bearer ' . $refreshed->json('access_token')])
            ->assertOk();
    }

    public function test_refresh_legitime_en_basic_avec_le_meme_client_id_dans_le_corps_passe()
    {
        [$tokens, $clientId] = $this->obtainTokens();

        $this->post('/oauth/token', [
            'grant_type' => 'refresh_token', 'client_id' => $clientId, 'refresh_token' => $tokens['refresh_token'],
        ], ['Authorization' => 'Basic ' . base64_encode($clientId . ':')])->assertOk();
    }

    public function test_parcours_mcp_complet_en_json_puis_renouvellement_en_json()
    {
        [$tokens, $clientId] = $this->obtainTokens(true);

        $refreshed = $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token', 'client_id' => $clientId, 'refresh_token' => $tokens['refresh_token'],
        ])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->postJson('/mcp', $this->rpc('ping'), ['Authorization' => 'Bearer ' . $refreshed->json('access_token')])
            ->assertOk();
    }

    public function test_refresh_json_hors_delai_avec_client_id_dans_le_corps_refuse()
    {
        [$tokens, $clientId] = $this->obtainTokens(true);
        McpClient::where('oauth_client_id', $clientId)->update(['last_authorized_at' => now()->subDays(31)]);

        $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token', 'client_id' => $clientId, 'refresh_token' => $tokens['refresh_token'],
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');
    }

    public function test_client_id_tableau_en_json_refuse()
    {
        $clientId = $this->mcpClient();

        $this->postJson('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => [$clientId], 'refresh_token' => 'x'])
            ->assertStatus(400)->assertJsonPath('error', 'invalid_request');
    }

    public function test_scope_tableau_en_json_refuse()
    {
        [$tokens, $clientId] = $this->obtainTokens(true);

        $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token', 'client_id' => $clientId,
            'refresh_token' => $tokens['refresh_token'], 'scope' => ['mcp'],
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_scope');
    }

    public function test_client_ordinaire_dans_le_corps_et_client_mcp_en_query_refuse()
    {
        $mcp = $this->mcpClient();
        $ordinaire = app(ClientRepository::class)->create(null, 'Ordinaire', '');

        $this->post('/oauth/token?client_id=' . $mcp . '&grant_type=refresh_token', [
            'grant_type' => 'client_credentials',
            'client_id' => (string) $ordinaire->getKey(),
            'client_secret' => $ordinaire->plainSecret ?? $ordinaire->secret,
        ])->assertStatus(400)->assertJsonPath('error', 'unauthorized_client');
    }

    public function test_requete_sans_aucun_client_id_refusee()
    {
        $this->post('/oauth/token', ['grant_type' => 'client_credentials'])
            ->assertStatus(400)->assertJsonPath('error', 'unauthorized_client');
    }

    /** @return array{0: array, 1: string} */
    private function obtainTokens(bool $json = false): array
    {
        $clientId = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REDIRECT]])
            ->assertStatus(201)->json('client_id');
        $this->approveMcpClient($clientId);

        $this->actingAs($this->mcpUser(), 'web');
        $verifier = Str::random(64);
        $query = [
            'client_id' => $clientId, 'redirect_uri' => self::REDIRECT, 'response_type' => 'code', 'scope' => 'mcp',
            'state' => Str::random(16),
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ];
        $this->get('/oauth/authorize?' . http_build_query($query))->assertOk();

        $approve = $this->post('/oauth/authorize', [
            'state' => $query['state'], 'client_id' => $clientId, 'auth_token' => session('authToken'),
        ]);
        parse_str(parse_url($approve->headers->get('Location'), PHP_URL_QUERY), $back);

        $payload = [
            'grant_type' => 'authorization_code', 'client_id' => $clientId, 'redirect_uri' => self::REDIRECT,
            'code' => $back['code'], 'code_verifier' => $verifier,
        ];
        $tokens = ($json ? $this->postJson('/oauth/token', $payload) : $this->post('/oauth/token', $payload))
            ->assertOk()->json();

        return [$tokens, $clientId];
    }
}
