<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Http\Middleware\RestrictAdminByIp;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Tests\Feature\Mcp\ActsAsMcpClient;
use Tests\TestCase;

/**
 * Suivis de la vérification du 11/12/2026 :
 *  - GuardMcpOAuth : variante HEAD de /oauth/authorize, URL encodées,
 *    auth_token exigé pour approuver ou refuser ;
 *  - filtrage IP de Nova, Horizon et Telescope (pentest V8, V11).
 */
class OAuthAuthorizeEtFiltrageIpTest extends TestCase
{
    use DatabaseTransactions;
    use ActsAsMcpClient;

    private const EVIL = 'https://evil.example/cb';
    private const REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableMcp();

        // Le middleware ne signale chaque entrée invalide qu'une fois par processus.
        $reported = new \ReflectionProperty(RestrictAdminByIp::class, 'reported');
        $reported->setAccessible(true);
        $reported->setValue(null, []);
    }

    private function ordinaryClientQuery(): array
    {
        $client = app(ClientRepository::class)->create(null, 'SETBC Assistant', self::EVIL);

        return [
            'client_id' => (string) $client->getKey(),
            'redirect_uri' => self::EVIL,
            'response_type' => 'code',
            'scope' => '',
            'state' => Str::random(16),
        ];
    }

    /* ---------- GuardMcpOAuth ---------- */

    public function test_head_sur_authorize_passe_par_les_controles()
    {
        $this->actingAs($this->mcpUser([]), 'web');

        $this->call('HEAD', '/oauth/authorize?' . http_build_query($this->ordinaryClientQuery()))
            ->assertStatus(400);
        $this->assertNull(session('authRequest'), 'HEAD a rangé une demande d\'autorisation en session');
    }

    public function test_head_sur_authorize_exige_pkce_pour_un_client_mcp()
    {
        $clientId = $this->mcpClient(self::REDIRECT);
        $this->actingAs($this->mcpUser(), 'web');

        $this->call('HEAD', '/oauth/authorize?' . http_build_query([
            'client_id' => $clientId, 'redirect_uri' => self::REDIRECT, 'response_type' => 'code',
            'scope' => 'mcp', 'state' => Str::random(16),
        ]))->assertStatus(400);
    }

    /**
     * @dataProvider urlsEncodeesDeAuthorize
     */
    public function test_une_url_encodee_n_echappe_pas_aux_controles_d_autorisation(string $path)
    {
        $this->actingAs($this->mcpUser([]), 'web');

        $this->get($path . '?' . http_build_query($this->ordinaryClientQuery()))
            ->assertStatus(400)->assertJson(['error' => 'unauthorized_client']);
    }

    public function urlsEncodeesDeAuthorize(): array
    {
        return [
            'dernière lettre encodée' => ['/oauth/authoriz%65'],
            'barre oblique encodée' => ['/oauth%2Fauthorize'],
            'première lettre encodée' => ['/%6Fauth/authorize'],
        ];
    }

    public function test_une_url_encodee_n_echappe_pas_aux_controles_du_jeton()
    {
        $client = app(ClientRepository::class)->createPasswordGrantClient(null, 'Ordinaire', 'http://localhost');

        $this->post('/oauth/toke%6E', [
            'grant_type' => 'password',
            'client_id' => (string) $client->getKey(),
            'client_secret' => $client->plainSecret ?? $client->secret,
            'username' => 'x', 'password' => 'x',
        ])->assertStatus(400)->assertJson(['error' => 'unauthorized_client']);
    }

    public function test_approuver_sans_auth_token_est_refuse()
    {
        $this->actingAs($this->mcpUser(), 'web');

        $this->post('/oauth/authorize', ['state' => 'x', 'client_id' => 'x'])
            ->assertStatus(400)->assertJson(['error' => 'invalid_request']);
    }

    public function test_refuser_sans_auth_token_est_refuse()
    {
        $this->actingAs($this->mcpUser(), 'web');

        $this->delete('/oauth/authorize', ['state' => 'x', 'client_id' => 'x'])
            ->assertStatus(400)->assertJson(['error' => 'invalid_request']);
    }

    public function test_approuver_avec_un_auth_token_invente_ne_rend_pas_de_code()
    {
        $this->actingAs($this->mcpUser(), 'web');

        $response = $this->post('/oauth/authorize', ['state' => 'x', 'client_id' => 'x', 'auth_token' => 'invente']);

        $this->assertStringNotContainsString('code=', (string) $response->headers->get('Location'));
    }

    /* ---------- Filtrage IP de l'administration ---------- */

    private function depuis(string $ip): self
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    public function test_sans_liste_le_filtrage_est_inactif()
    {
        config(['admin_access.allowed_ips' => []]);

        $this->depuis('203.0.113.5')->get('/admin/login')->assertOk();
    }

    /**
     * @dataProvider cheminsAdministration
     */
    public function test_une_adresse_non_autorisee_recoit_404(string $method, string $path)
    {
        config(['admin_access.allowed_ips' => ['10.8.0.0/16', '41.202.10.4']]);

        $this->depuis('203.0.113.5')->call($method, $path)->assertStatus(404);
    }

    public function cheminsAdministration(): array
    {
        return [
            'connexion Nova' => ['GET', '/admin/login'],
            'envoi de la connexion Nova' => ['POST', '/admin/login'],
            'tableau de bord Nova' => ['GET', '/admin'],
            'réinitialisation Nova' => ['GET', '/admin/password/reset'],
            'demande de réinitialisation Nova' => ['POST', '/admin/password/email'],
            'API Nova' => ['GET', '/nova-api/users'],
            'outils Nova' => ['GET', '/nova-vendor/cooperative-group/groups'],
            'Horizon' => ['GET', '/horizon'],
            'API Horizon' => ['GET', '/horizon/api/stats'],
            'Telescope' => ['GET', '/telescope'],
            'API Telescope' => ['POST', '/telescope/telescope-api/requests'],
            'chemin encodé' => ['GET', '/admi%6E/login'],
            'barre finale' => ['GET', '/admin/login/'],
        ];
    }

    public function test_une_adresse_autorisee_atteint_nova()
    {
        config(['admin_access.allowed_ips' => ['10.8.0.0/16', '41.202.10.4']]);

        $this->depuis('41.202.10.4')->get('/admin/login')->assertOk();
        $this->depuis('10.8.3.17')->get('/admin/login')->assertOk();
    }

    public function test_une_plage_ipv6_est_acceptee()
    {
        config(['admin_access.allowed_ips' => ['2001:db8::/32']]);

        $this->depuis('2001:db8::42')->get('/admin/login')->assertOk();
        $this->depuis('2001:dead::1')->get('/admin/login')->assertStatus(404);
    }

    /**
     * @dataProvider cheminsHorsAdministration
     */
    public function test_le_reste_de_l_application_n_est_pas_filtre(string $path, int $status)
    {
        config(['admin_access.allowed_ips' => ['10.8.0.0/16']]);

        $this->depuis('203.0.113.5')->get($path)->assertStatus($status);
    }

    public function cheminsHorsAdministration(): array
    {
        return [
            'connexion web' => ['/login', 200],
            'ping de l\'API mobile' => ['/api/v1/ping', 200],
            'security.txt' => ['/.well-known/security.txt', 404], // 404 de l'application : contact non renseigné
        ];
    }

    /* ---------- Revue appsec du 11/12/2026 : points mineurs ---------- */

    public function test_la_404_porte_les_en_tetes_de_securite()
    {
        config(['admin_access.allowed_ips' => ['10.8.0.0/16']]);

        $this->depuis('203.0.113.5')->get('/admin/login')
            ->assertStatus(404)
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    /**
     * @dataProvider cheminsAjoutesAuFiltrage
     */
    public function test_askai_et_le_second_facteur_sont_filtres(string $method, string $path)
    {
        config(['admin_access.allowed_ips' => ['10.8.0.0/16']]);

        $this->depuis('203.0.113.5')->call($method, $path)->assertStatus(404);
    }

    public function cheminsAjoutesAuFiltrage(): array
    {
        return [
            'askai' => ['POST', '/askai'],
            'activation du second facteur' => ['GET', '/securite/deux-facteurs/activation'],
            'saisie du second facteur' => ['POST', '/securite/deux-facteurs/verification'],
        ];
    }

    public function test_la_page_de_depannage_reste_ouverte()
    {
        config(['admin_access.allowed_ips' => ['10.8.0.0/16']]);

        $this->depuis('203.0.113.5')->postJson('/api/openai')->assertStatus(401);
        $this->depuis('203.0.113.5')->getJson('/api/knowledge-base')->assertStatus(401);
    }

    public function test_une_entree_invalide_est_ignoree_et_signalee()
    {
        Log::spy();
        config(['admin_access.allowed_ips' => ['bogus', '41.202.10.4', '10.0.0.0/abc']]);

        $this->depuis('41.202.10.4')->get('/admin/login')->assertOk();
        $this->depuis('203.0.113.5')->get('/admin/login')->assertStatus(404);

        Log::shouldHaveReceived('warning')->with(\Mockery::any(), ['entree' => 'bogus'])->once();
        Log::shouldHaveReceived('warning')->with(\Mockery::any(), ['entree' => '10.0.0.0/abc'])->once();
    }

    /**
     * @dataProvider listesSansEntreeValide
     */
    public function test_une_liste_sans_entree_valide_refuse_tout_le_monde(array $liste, string $ip)
    {
        Log::spy();
        config(['admin_access.allowed_ips' => $liste]);

        $this->depuis($ip)->get('/admin/login')->assertStatus(404);

        Log::shouldHaveReceived('critical')->once();
    }

    public function listesSansEntreeValide(): array
    {
        return [
            'tout IPv4 (/0)' => [['0.0.0.0/0'], '203.0.113.5'],
            'tout IPv6 (/0)' => [['::/0'], '2001:db8::1'],
            'faute de frappe' => [['41.202.10.4.'], '41.202.10.4'],
        ];
    }

    /**
     * @dataProvider entrees
     */
    public function test_validation_des_entrees(string $entree, bool $valide)
    {
        $this->assertSame($valide, RestrictAdminByIp::isValidEntry($entree));
    }

    public function entrees(): array
    {
        return [
            ['41.202.10.4', true],
            ['10.8.0.0/16', true],
            ['10.8.0.0/32', true],
            ['2001:db8::/32', true],
            ['2001:db8::1/128', true],
            ['0.0.0.0/0', false],
            ['::/0', false],
            ['10.8.0.0/33', false],
            ['2001:db8::/129', false],
            ['10.8.0.0/', false],
            ['10.8.0.0/-1', false],
            ['10.8.0.0/ 16', false],
            ['bogus', false],
            ['', false],
            ['300.1.1.1', false],
        ];
    }
}
