<?php

namespace Tests\Feature\Security;

use App\Http\Livewire\Mcp\Connections;
use App\Models\McpClient;
use App\Models\Role;
use App\Models\User;
use App\Support\McpAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Livewire\Livewire;
use Tests\Feature\Mcp\ActsAsMcpClient;
use Tests\TestCase;

/**
 * Recette QA de feature/securite-oauth-routes-passport (pentest V5, V6) :
 * parcours légitimes à ne pas casser et contournements de la seconde barrière.
 */
class RecetteOAuthRoutesPassportTest extends TestCase
{
    use DatabaseTransactions;
    use ActsAsMcpClient;

    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';
    private const EVIL = 'https://evil.example/cb';

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableMcp();
    }

    /* ---------- Parcours légitimes ---------- */

    public function test_le_jeton_mobile_cree_au_login_ouvre_l_api_v1()
    {
        app(ClientRepository::class)->createPersonalAccessClient(null, 'Client de recette', 'http://localhost');
        $cooperative = \App\Models\Agribusiness::factory()->create(['status' => 1, 'manager' => 'Gérant recette', 'pos_id' => 'POS-RECETTE']);
        $delegue = User::factory()->create([
            'type' => 'DELEGUE', 'agribusiness_id' => $cooperative->id,
            'password' => Hash::make('Recette#2026a'), 'is_active' => 1, 'first_activation' => 0,
        ]);
        DB::table('role_user')->insert([
            'role_id' => (string) Role::firstOrCreate(['name' => 'DELEGUE'])->id,
            'user_id' => $delegue->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $token = $this->withHeader('version-app', 'V 1.17.0')
            ->postJson('/api/v1/login', ['login' => $delegue->username, 'password' => 'Recette#2026a'])
            ->assertOk()->json('success.token');
        $this->assertNotEmpty($token);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer ' . $token, 'version-app' => 'V 1.17.0'])
            ->assertOk();
    }

    /**
     * Revue appsec : /oauth/token n'est plus ouvert qu'aux clients MCP. Les
     * grants des clients ordinaires (password, client_credentials,
     * personal_access, refresh_token) ne servent à aucun parcours légitime.
     *
     * @dataProvider grantsDesClientsOrdinaires
     */
    public function test_un_client_ordinaire_n_obtient_plus_de_jeton(string $grant, array $extra, bool $viaBasic)
    {
        $client = app(ClientRepository::class)->createPasswordGrantClient(null, 'Ordinaire recette', 'http://localhost');
        $secret = $client->plainSecret ?? $client->secret;

        $data = array_merge(['grant_type' => $grant], $extra);
        $headers = [];
        if ($viaBasic) {
            $headers['Authorization'] = 'Basic ' . base64_encode($client->getKey() . ':' . $secret);
        } else {
            $data += ['client_id' => (string) $client->getKey(), 'client_secret' => $secret];
        }

        $this->post('/oauth/token', $data, $headers)
            ->assertStatus(400)->assertJson(['error' => 'unauthorized_client']);
    }

    public function grantsDesClientsOrdinaires(): array
    {
        $password = ['username' => 'inexistant@example.test', 'password' => 'x'];

        return [
            'password' => ['password', $password, false],
            'password en Basic' => ['password', $password, true],
            'client_credentials' => ['client_credentials', [], false],
            'client_credentials en Basic' => ['client_credentials', [], true],
            'personal_access' => ['personal_access', ['user_id' => '1'], false],
            'refresh_token' => ['refresh_token', ['refresh_token' => 'faux'], false],
        ];
    }

    public function test_client_id_ambigu_entre_le_corps_et_basic_refuse()
    {
        $clientId = $this->mcpClient();
        $autre = app(ClientRepository::class)->create(null, 'Autre', self::EVIL);

        $this->post('/oauth/token', [
            'grant_type' => 'refresh_token', 'client_id' => $clientId, 'refresh_token' => 'x',
        ], ['Authorization' => 'Basic ' . base64_encode($autre->getKey() . ':x')])
            ->assertStatus(400)->assertJson(['error' => 'invalid_request']);
    }

    public function test_client_id_en_query_string_ignore()
    {
        // league ne lit jamais la query string sur /oauth/token : le middleware non plus.
        $clientId = $this->mcpClient();

        $this->post('/oauth/token?client_id=' . $clientId, ['grant_type' => 'password', 'username' => 'x', 'password' => 'x'])
            ->assertStatus(400)->assertJson(['error' => 'unauthorized_client']);
    }

    public function test_parcours_mcp_complet_puis_renouvellement()
    {
        $tokens = $this->obtainTokens();
        $clientId = McpClient::latest('id')->value('oauth_client_id');

        $refreshed = $this->post('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $clientId,
            'refresh_token' => $tokens['refresh_token'],
        ])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->postJson('/mcp', $this->rpc('ping'), ['Authorization' => 'Bearer ' . $refreshed->json('access_token')])
            ->assertOk();
    }

    public function test_un_porteur_mcp_acces_seul_voit_et_retire_sa_connexion()
    {
        $clientId = $this->mcpClient();
        $moi = $this->mcpUser([McpAccess::ACCESS]);
        $tokenId = $this->insertToken($clientId, (string) $moi->getKey());
        $this->actingAs($moi, 'web');

        Livewire::test(Connections::class)
            ->assertSee('Claude')
            ->assertDontSee('Clients approuvés')
            ->call('revoke', $clientId, (string) $moi->getKey())
            ->assertOk();

        $this->assertTrue((bool) DB::table('oauth_access_tokens')->where('id', $tokenId)->value('revoked'));
        // Le client lui-même reste approuvé : « Retirer » ne supprime pas le client.
        $this->assertTrue(McpClient::isApprovedClient($clientId));
    }

    public function test_les_routes_de_jetons_de_l_utilisateur_restent_reservees_au_proprietaire()
    {
        $clientId = $this->mcpClient();
        $autre = $this->mcpUser();
        $tokenAutre = $this->insertToken($clientId, (string) $autre->getKey());

        $this->get('/oauth/tokens')->assertRedirect(); // non connecté

        $this->actingAs($this->mcpUser(), 'web');
        $this->deleteJson('/oauth/tokens/' . $tokenAutre)->assertStatus(404);
        $this->assertFalse((bool) DB::table('oauth_access_tokens')->where('id', $tokenAutre)->value('revoked'));
    }

    /* ---------- Contournements de la seconde barrière ---------- */

    public function test_code_d_un_client_ordinaire_refuse_meme_en_authentification_basic()
    {
        $client = app(ClientRepository::class)->create(null, 'SETBC Assistant', self::EVIL);
        $basic = base64_encode($client->getKey() . ':' . ($client->plainSecret ?? $client->secret));

        $this->post('/oauth/token', [
            'grant_type' => 'authorization_code',
            'redirect_uri' => self::EVIL,
            'code' => 'x',
        ], ['Authorization' => 'Basic ' . $basic])
            ->assertStatus(400)->assertJson(['error' => 'unauthorized_client']);
    }

    public function test_approbation_fabriquee_sans_ecran_de_consentement_ne_rend_pas_de_code()
    {
        $client = app(ClientRepository::class)->create(null, 'SETBC Assistant', self::EVIL);
        $this->actingAs($this->mcpUser([]), 'web');

        $response = $this->post('/oauth/authorize', [
            'state' => 'x', 'client_id' => (string) $client->getKey(), 'auth_token' => 'forge',
        ]);

        $location = (string) $response->headers->get('Location');
        $this->assertStringNotContainsString('code=', $location);
        $this->assertStringNotContainsString('evil.example', $location);
    }

    public function test_client_ordinaire_refuse_meme_si_mcp_desactive()
    {
        config(['mcp.enabled' => false]);
        $client = app(ClientRepository::class)->create(null, 'SETBC Assistant', self::EVIL);
        $this->actingAs($this->mcpUser([]), 'web');

        $this->get('/oauth/authorize?' . http_build_query([
            'client_id' => (string) $client->getKey(), 'redirect_uri' => self::EVIL,
            'response_type' => 'code', 'state' => 'abcdefgh',
        ]))->assertStatus(400)->assertJson(['error' => 'unauthorized_client']);
    }

    /**
     * Le contrôle « reconnexion depuis moins de mcp.refresh_token_days » repose
     * sur client_id lu dans le corps. Passport accepte aussi l'identifiant du
     * client en authentification HTTP Basic.
     */
    public function test_renouvellement_mcp_trop_ancien_refuse_meme_en_authentification_basic()
    {
        $tokens = $this->obtainTokens();
        $clientId = McpClient::latest('id')->value('oauth_client_id');
        McpClient::where('oauth_client_id', $clientId)->update(['last_authorized_at' => now()->subDays(31)]);

        $response = $this->post('/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $tokens['refresh_token'],
        ], ['Authorization' => 'Basic ' . base64_encode($clientId . ':')]);

        $this->assertNotSame(200, $response->getStatusCode(), 'Renouvellement accepté hors délai via Basic : ' . $response->getContent());
    }

    public function test_renouvellement_mcp_en_basic_ne_peut_pas_vider_le_scope()
    {
        $tokens = $this->obtainTokens();
        $clientId = McpClient::latest('id')->value('oauth_client_id');

        $response = $this->post('/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $tokens['refresh_token'],
            'scope' => '',
        ], ['Authorization' => 'Basic ' . base64_encode($clientId . ':')]);

        // Passport ne peut que restreindre les scopes d'un renouvellement : le jeton
        // rendu doit rester limité à « mcp » (pas de jeton sans scope).
        if ($response->getStatusCode() === 200) {
            $payload = json_decode(base64_decode(strtr(explode('.', $response->json('access_token'))[1], '-_', '+/')), true);
            $this->assertSame(['mcp'], $payload['scopes']);
        } else {
            $this->assertSame(400, $response->getStatusCode());
        }
    }

    /* ---------- Suppression d'un client approuvé ---------- */

    public function test_apres_suppression_le_renouvellement_est_refuse()
    {
        $tokens = $this->obtainTokens();
        $clientId = McpClient::latest('id')->value('oauth_client_id');

        $this->actingAs($this->mcpUser([McpAccess::ACCESS, McpAccess::JOURNAL]), 'web');
        Livewire::test(Connections::class)->call('remove', $clientId)->assertOk();

        $this->post('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $clientId,
            'refresh_token' => $tokens['refresh_token'],
        ])->assertStatus(400)->assertJsonPath('error', 'unauthorized_client'); // le client n'est plus MCP

        $this->app['auth']->forgetGuards();
        $this->postJson('/mcp', $this->rpc('ping'), ['Authorization' => 'Bearer ' . $tokens['access_token']])
            ->assertStatus(401);
    }

    public function test_suppression_n_affecte_pas_les_autres_clients()
    {
        $cible = $this->mcpClient();
        $autre = $this->mcpClient();
        $user = $this->mcpUser([McpAccess::ACCESS, McpAccess::JOURNAL]);
        $tokenAutre = $this->insertToken($autre, (string) $user->getKey());
        $mobile = app(ClientRepository::class)->createPersonalAccessClient(null, 'Mobile', 'http://localhost');
        $tokenMobile = $this->insertToken((string) $mobile->getKey(), (string) $user->getKey(), '[]');

        $this->actingAs($user, 'web');
        Livewire::test(Connections::class)->call('remove', $cible)->assertOk();

        $this->assertTrue(McpClient::isApprovedClient($autre));
        $this->assertFalse((bool) DB::table('oauth_access_tokens')->where('id', $tokenAutre)->value('revoked'));
        $this->assertFalse((bool) DB::table('oauth_access_tokens')->where('id', $tokenMobile)->value('revoked'));
        $this->assertFalse((bool) DB::table('oauth_clients')->where('id', $mobile->getKey())->value('revoked'));
    }

    public function test_suppression_d_un_client_inconnu_ou_deja_supprime_rend_404()
    {
        $clientId = $this->mcpClient();
        $this->actingAs($this->mcpUser([McpAccess::ACCESS, McpAccess::JOURNAL]), 'web');

        Livewire::test(Connections::class)->call('remove', $clientId)->assertOk();

        foreach ([$clientId, (string) Str::uuid()] as $id) {
            try {
                Livewire::test(Connections::class)->call('remove', $id);
                $this->fail('Suppression acceptée pour ' . $id);
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
                $this->assertTrue(true); // firstOrFail : 404 en HTTP
            }
        }
        $this->assertSame(1, DB::table('mcp_logs')->where('event', 'client.remove')->where('oauth_client_id', $clientId)->count());
    }

    public function test_un_client_non_mcp_ne_peut_pas_etre_supprime_par_l_ecran()
    {
        $mobile = app(ClientRepository::class)->createPersonalAccessClient(null, 'Mobile', 'http://localhost');
        $this->actingAs($this->mcpUser([McpAccess::ACCESS, McpAccess::JOURNAL]), 'web');

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        try {
            Livewire::test(Connections::class)->call('remove', (string) $mobile->getKey());
        } finally {
            $this->assertFalse((bool) DB::table('oauth_clients')->where('id', $mobile->getKey())->value('revoked'));
        }
        $this->assertFalse((bool) DB::table('oauth_clients')->where('id', $mobile->getKey())->value('revoked'));
    }

    public function test_un_client_approuve_sans_jeton_apparait_dans_la_liste()
    {
        $clientId = $this->mcpClient();
        McpClient::where('oauth_client_id', $clientId)->update(['client_name' => 'Pentest Panelys']);
        $this->actingAs($this->mcpUser([McpAccess::ACCESS, McpAccess::JOURNAL]), 'web');

        Livewire::test(Connections::class)
            ->assertSee('Clients approuvés')
            ->assertSee('Pentest Panelys')
            ->assertSeeHtml("remove('" . $clientId . "')");
    }

    /* ---------- Outils ---------- */

    private function insertToken(string $clientId, string $userId, string $scopes = '["mcp"]'): string
    {
        $id = 'tok-' . Str::random(30);
        DB::table('oauth_access_tokens')->insert([
            'id' => $id, 'user_id' => $userId, 'client_id' => $clientId, 'name' => null,
            'scopes' => $scopes, 'revoked' => false,
            'created_at' => now(), 'updated_at' => now(), 'expires_at' => now()->addHour(),
        ]);

        return $id;
    }

    private function obtainTokens(): array
    {
        $clientId = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REDIRECT]])
            ->assertStatus(201)->json('client_id');
        $this->approveMcpClient($clientId);

        $this->actingAs($this->mcpUser(), 'web');
        $verifier = Str::random(64);
        $query = [
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT,
            'response_type' => 'code',
            'scope' => 'mcp',
            'state' => Str::random(16),
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ];
        $this->get('/oauth/authorize?' . http_build_query($query))->assertOk();

        $approve = $this->post('/oauth/authorize', [
            'state' => $query['state'], 'client_id' => $clientId, 'auth_token' => session('authToken'),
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
}
