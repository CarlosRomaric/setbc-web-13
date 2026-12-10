<?php

namespace Tests\Feature\Mcp;

use App\Models\McpClient;
use App\Models\McpLog;
use App\Support\McpAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Tests\TestCase;

/**
 * Le chemin OAuth que suit Claude : métadonnées, enregistrement, autorisation
 * (PKCE S256, scope mcp, permission), échange du code — puis /mcp avec le VRAI
 * jeton obtenu, pour vérifier la chaîne de bout en bout.
 */
class McpOAuthTest extends TestCase
{
    use DatabaseTransactions;
    use ActsAsMcpClient;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableMcp();
    }

    public function test_les_metadonnees_pointent_vers_passport_et_le_scope_mcp()
    {
        $this->getJson('/.well-known/oauth-protected-resource/mcp')
            ->assertOk()
            ->assertJson([
                'resource' => 'https://setbc.test/mcp',
                'authorization_servers' => ['https://setbc.test'],
                'scopes_supported' => ['mcp'],
            ]);

        $this->getJson('/.well-known/oauth-authorization-server')
            ->assertOk()
            ->assertJson([
                'issuer' => 'https://setbc.test',
                'authorization_endpoint' => 'https://setbc.test/oauth/authorize',
                'token_endpoint' => 'https://setbc.test/oauth/token',
                'registration_endpoint' => 'https://setbc.test/oauth/register',
                'code_challenge_methods_supported' => ['S256'],
                'token_endpoint_auth_methods_supported' => ['none'],
            ]);
    }

    public function test_enregistrement_d_un_client_claude_public_et_journalise()
    {
        $response = $this->postJson('/oauth/register', [
            'client_name' => 'Claude',
            'redirect_uris' => [self::REDIRECT, 'http://localhost:53682/callback'],
            'token_endpoint_auth_method' => 'none',
            'grant_types' => ['authorization_code', 'refresh_token'],
        ]);

        $response->assertStatus(201)->assertJsonPath('token_endpoint_auth_method', 'none');
        $clientId = $response->json('client_id');

        $this->assertTrue(McpClient::isMcpClient($clientId));
        $this->assertNull(Client::find($clientId)->secret, 'un client public n\'a pas de secret');
        $this->assertDatabaseHas('mcp_logs', ['event' => 'oauth.register', 'oauth_client_id' => $clientId, 'http_status' => 201]);
    }

    /** @dataProvider adressesAcceptees */
    public function test_enregistrement_accepte_les_adresses_des_clients_claude($uri)
    {
        $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [$uri]])
            ->assertStatus(201);
    }

    public function adressesAcceptees(): array
    {
        return [
            'claude.ai' => ['https://claude.ai/api/mcp/auth_callback'],
            'claude.com' => ['https://claude.com/api/mcp/auth_callback'],
            'Claude Code' => ['http://localhost:53682/callback'],
            'Claude Desktop via mcp-remote' => ['http://localhost:3334/oauth/callback'],
            'mcp-remote en 127.0.0.1' => ['http://127.0.0.1:20304/oauth/callback'],
        ];
    }

    /** @dataProvider adressesRefusees */
    public function test_enregistrement_refuse_hors_des_adresses_de_claude($uri)
    {
        $this->postJson('/oauth/register', ['redirect_uris' => [$uri]])
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_client_metadata');

        $this->assertDatabaseHas('mcp_logs', ['event' => 'oauth.register', 'http_status' => 400]);
    }

    public function adressesRefusees(): array
    {
        return [
            'site tiers' => ['https://evil.example/callback'],
            'claude en http' => ['http://claude.ai/api/mcp/auth_callback'],
            'suffixe ajouté' => ['https://claude.ai/api/mcp/auth_callback/../x'],
            'virgule (liste Passport)' => ['https://claude.ai/api/mcp/auth_callback,https://evil.example'],
            'port non numérique' => ['http://localhost:abc/callback'],
            'hôte local déguisé' => ['http://localhost:1234.evil.example/callback'],
            'autre chemin local' => ['http://localhost:3334/oauth/callback/../steal'],
            'local sans port' => ['http://localhost/oauth/callback'],
        ];
    }

    public function test_enregistrement_d_un_client_confidentiel_refuse()
    {
        $this->postJson('/oauth/register', [
            'redirect_uris' => [self::REDIRECT],
            'token_endpoint_auth_method' => 'client_secret_basic',
        ])->assertStatus(400);
    }

    public function test_autorisation_sans_pkce_s256_refusee()
    {
        $clientId = $this->mcpClient();
        $this->actingAs($this->mcpUser(), 'web');

        $this->get('/oauth/authorize?' . http_build_query($this->authorizeQuery($clientId, ['code_challenge' => null, 'code_challenge_method' => null])))
            ->assertStatus(400);
        $this->get('/oauth/authorize?' . http_build_query($this->authorizeQuery($clientId, ['code_challenge_method' => 'plain'])))
            ->assertStatus(400);
    }

    public function test_autorisation_avec_un_autre_scope_refusee()
    {
        $clientId = $this->mcpClient();
        $this->actingAs($this->mcpUser(), 'web');

        $this->get('/oauth/authorize?' . http_build_query($this->authorizeQuery($clientId, ['scope' => 'mcp *'])))
            ->assertStatus(400);
    }

    public function test_le_scope_mcp_est_refuse_a_un_client_qui_n_est_pas_mcp()
    {
        $client = app(ClientRepository::class)->create(null, 'Autre', self::REDIRECT, null, false, false, false);
        $this->actingAs($this->mcpUser(), 'web');

        $this->get('/oauth/authorize?' . http_build_query($this->authorizeQuery((string) $client->getKey())))
            ->assertStatus(400);

        $this->post('/oauth/token', ['grant_type' => 'password', 'client_id' => (string) $client->getKey(), 'scope' => 'mcp'])
            ->assertStatus(400);
    }

    public function test_sans_permission_pas_d_ecran_de_consentement()
    {
        $clientId = $this->mcpClient();
        $user = $this->mcpUser([]);
        $this->actingAs($user, 'web');

        $response = $this->get('/oauth/authorize?' . http_build_query($this->authorizeQuery($clientId)));

        $response->assertStatus(403)->assertSee(McpAccess::ACCESS)->assertDontSee('Autoriser</button>', false);
        $this->assertNull(session('authToken'));
        $this->assertDatabaseHas('mcp_logs', ['event' => 'oauth.denied', 'user_id' => (string) $user->getKey()]);
    }

    public function test_un_client_mcp_ne_peut_pas_utiliser_le_grant_password()
    {
        $clientId = $this->mcpClient();

        $this->post('/oauth/token', ['grant_type' => 'password', 'client_id' => $clientId])
            ->assertStatus(400)
            ->assertJsonPath('error', 'unsupported_grant_type');
    }

    public function test_renouvellement_refuse_apres_trente_jours_sans_connexion()
    {
        $clientId = $this->mcpClient();
        McpClient::where('oauth_client_id', $clientId)->update(['last_authorized_at' => now()->subDays(31)]);

        $this->post('/oauth/token', ['grant_type' => 'refresh_token', 'client_id' => $clientId, 'refresh_token' => 'x'])
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_grant');
    }

    public function test_parcours_complet_de_claude_jusqu_a_un_appel_mcp()
    {
        // 1. Claude s'enregistre.
        $clientId = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REDIRECT]])
            ->assertStatus(201)->json('client_id');

        // 1 bis. Pentest V5 : un administrateur approuve le client.
        $this->approveMcpClient($clientId);

        // 2. L'utilisateur, connecté au back-office, voit l'écran de consentement.
        $user = $this->mcpUser();
        $this->actingAs($user, 'web');
        $verifier = Str::random(64);
        $query = $this->authorizeQuery($clientId, [
            'scope' => null, // les clients MCP ne l'envoient pas toujours : ajouté d'office
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ]);
        $consent = $this->get('/oauth/authorize?' . http_build_query($query));
        $consent->assertOk()->assertSee('Autoriser');

        // 3. Il accepte : retour vers Claude avec un code.
        $approve = $this->post('/oauth/authorize', [
            'state' => $query['state'],
            'client_id' => $clientId,
            'auth_token' => session('authToken'),
        ]);
        $approve->assertRedirect();
        parse_str(parse_url($approve->headers->get('Location'), PHP_URL_QUERY), $back);
        $this->assertSame($query['state'], $back['state']);

        // 4. Claude échange le code (avec le vérificateur PKCE) contre un jeton.
        $tokens = $this->post('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT,
            'code' => $back['code'],
            'code_verifier' => $verifier,
        ]);
        $tokens->assertOk();
        $this->assertNotNull(McpClient::where('oauth_client_id', $clientId)->value('last_authorized_at'));

        // Le jeton n'est PAS dans le journal.
        $log = McpLog::where('event', 'oauth.token')->latest('id')->first();
        $this->assertStringNotContainsString($tokens->json('access_token'), $log->response);
        $this->assertStringNotContainsString($back['code'], $log->request);

        // 5. Avec ce vrai jeton, /mcp répond.
        $this->app['auth']->forgetGuards();
        $this->postJson('/mcp', $this->rpc('tools/list'), ['Authorization' => 'Bearer ' . $tokens->json('access_token')])
            ->assertOk()
            ->assertJsonPath('result.tools.0.name', 'setbc_guide');
    }

    /**
     * Le vendor de Passport sur QA force les dates des jetons à NULL (retouche de
     * janvier 2025). L'âge du jeton doit se lire dans le JWT, pas en base — sinon
     * tout jeton paraît expiré et mcp-remote boucle sur le consentement.
     */
    public function test_l_age_du_jeton_se_lit_dans_le_jwt_meme_sans_date_en_base()
    {
        $accessToken = $this->obtainAccessToken();
        DB::table('oauth_access_tokens')->update(['created_at' => null, 'updated_at' => null, 'expires_at' => null]);

        $this->app['auth']->forgetGuards();
        $this->postJson('/mcp', $this->rpc('ping'), ['Authorization' => 'Bearer ' . $accessToken])
            ->assertOk();

        $this->travel(61)->minutes();
        $this->app['auth']->forgetGuards();
        $this->postJson('/mcp', $this->rpc('ping'), ['Authorization' => 'Bearer ' . $accessToken])
            ->assertStatus(401)
            ->assertJsonPath('error_description', 'The access token has expired');
    }

    /**
     * Revue appsec du lot 1 (pentest V6) : un renouvellement avec « scope= »
     * vide rendait un jeton sans scope, accepté par toute l'API mobile.
     */
    public function test_un_renouvellement_ne_peut_pas_demander_un_autre_scope_que_mcp()
    {
        $tokens = $this->obtainTokens();
        $clientId = McpClient::latest('id')->value('oauth_client_id');

        foreach (['', 'profile', 'mcp *'] as $scope) {
            $this->post('/oauth/token', [
                'grant_type' => 'refresh_token',
                'client_id' => $clientId,
                'refresh_token' => $tokens['refresh_token'],
                'scope' => $scope,
            ])->assertStatus(400)->assertJsonPath('error', 'invalid_scope');
        }

        // Sans paramètre scope, le renouvellement fonctionne toujours.
        $this->post('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $clientId,
            'refresh_token' => $tokens['refresh_token'],
        ])->assertOk();
    }

    public function test_un_vrai_jeton_mcp_n_ouvre_pas_l_api_mobile()
    {
        $accessToken = $this->obtainAccessToken();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer ' . $accessToken])->assertStatus(401);
    }

    /** Enregistrement, consentement, échange du code : le jeton d'accès obtenu. */
    private function obtainAccessToken(): string
    {
        return $this->obtainTokens()['access_token'];
    }

    /** Enregistrement, consentement, échange du code : la réponse de /oauth/token. */
    private function obtainTokens(): array
    {
        $clientId = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REDIRECT]])
            ->json('client_id');
        $this->approveMcpClient($clientId);

        $this->actingAs($this->mcpUser(), 'web');
        $verifier = Str::random(64);
        $query = $this->authorizeQuery($clientId, [
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ]);
        $this->get('/oauth/authorize?' . http_build_query($query))->assertOk();

        $approve = $this->post('/oauth/authorize', [
            'state' => $query['state'],
            'client_id' => $clientId,
            'auth_token' => session('authToken'),
        ]);
        parse_str(parse_url($approve->headers->get('Location'), PHP_URL_QUERY), $back);

        return $this->post('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT,
            'code' => $back['code'],
            'code_verifier' => $verifier,
        ])->assertOk()->json();
    }

    private function authorizeQuery(string $clientId, array $overrides = []): array
    {
        $query = array_merge([
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT,
            'response_type' => 'code',
            'scope' => 'mcp',
            'state' => Str::random(16),
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', 'verifier', true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], $overrides);

        return array_filter($query, function ($value) {
            return $value !== null;
        });
    }
}
