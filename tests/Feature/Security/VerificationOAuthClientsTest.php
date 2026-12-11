<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Tests\Feature\Mcp\ActsAsMcpClient;
use Tests\TestCase;

/**
 * Vérification des corrections du pentest, 11/12/2026.
 *
 * Les routes de gestion de Passport laissaient n'importe quel compte web créer
 * un client OAuth ordinaire (non MCP, donc sans approbation), puis obtenir le
 * consentement d'un autre utilisateur et un jeton accepté par /api/v1 : la
 * chaîne V5 / V6 du pentest, rouverte.
 */
class VerificationOAuthClientsTest extends TestCase
{
    use DatabaseTransactions;
    use ActsAsMcpClient;

    private const EVIL = 'https://evil.example/cb';

    /**
     * @dataProvider routesDeGestion
     */
    public function test_les_routes_de_gestion_de_passport_ne_sont_plus_publiees(string $method, string $uri)
    {
        $this->assertFalse(
            collect(Route::getRoutes()->getRoutes())->contains(function ($route) use ($method, $uri) {
                return $route->uri() === $uri && in_array($method, $route->methods(), true);
            }),
            "$method /$uri est encore publiée"
        );
    }

    public function routesDeGestion(): array
    {
        return [
            'liste des clients' => ['GET', 'oauth/clients'],
            'création de client' => ['POST', 'oauth/clients'],
            'modification de client' => ['PUT', 'oauth/clients/{client_id}'],
            'suppression de client' => ['DELETE', 'oauth/clients/{client_id}'],
            'jetons personnels' => ['GET', 'oauth/personal-access-tokens'],
            'création de jeton personnel' => ['POST', 'oauth/personal-access-tokens'],
            'suppression de jeton personnel' => ['DELETE', 'oauth/personal-access-tokens/{token_id}'],
            'scopes' => ['GET', 'oauth/scopes'],
            'jeton transitoire' => ['POST', 'oauth/token/refresh'],
        ];
    }

    public function test_un_compte_web_ne_peut_plus_creer_de_client_ni_de_jeton_personnel()
    {
        $this->actingAs($this->mcpUser([]), 'web');

        $this->postJson('/oauth/clients', ['name' => 'SETBC Assistant', 'redirect' => self::EVIL])->assertStatus(404);
        $this->postJson('/oauth/personal-access-tokens', ['name' => 'x', 'scopes' => []])->assertStatus(404);
    }

    public function test_les_routes_d_autorisation_et_de_jeton_restent_publiees()
    {
        $this->assertTrue(Route::has('passport.authorizations.authorize'));
        $this->assertTrue(Route::has('passport.authorizations.approve'));
        $this->assertTrue(Route::has('passport.authorizations.deny'));
        $this->assertTrue(Route::has('passport.token'));
    }

    /**
     * Seconde barrière : un client ordinaire déjà créé (avant la fermeture des
     * routes) n'obtient ni l'écran de consentement ni l'échange de code.
     */
    public function test_un_client_ordinaire_n_obtient_pas_l_ecran_de_consentement()
    {
        $client = app(ClientRepository::class)->create(null, 'SETBC Assistant', self::EVIL);
        $this->actingAs($this->mcpUser([]), 'web');

        $this->get('/oauth/authorize?' . http_build_query([
            'client_id' => (string) $client->getKey(),
            'redirect_uri' => self::EVIL,
            'response_type' => 'code',
            'scope' => '',
            'state' => Str::random(16),
        ]))->assertStatus(400)->assertJson(['error' => 'unauthorized_client']);
    }

    public function test_un_client_ordinaire_ne_peut_pas_echanger_un_code()
    {
        $client = app(ClientRepository::class)->create(null, 'SETBC Assistant', self::EVIL);

        $this->post('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => (string) $client->getKey(),
            'client_secret' => $client->plainSecret ?? $client->secret,
            'redirect_uri' => self::EVIL,
            'code' => 'x',
        ])->assertStatus(400)->assertJson(['error' => 'unauthorized_client']);
    }
}
