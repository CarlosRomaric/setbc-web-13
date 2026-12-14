<?php

namespace Tests\Feature\Mcp;

use App\Http\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Tests\TestCase;

/**
 * Sur /oauth/*, les cookies doivent être déchiffrés AVANT l'ouverture de la
 * session. throttle:oauth placé devant le groupe web faisait remonter
 * StartSession au-dessus d'EncryptCookies : session lue et écrite en clair,
 * url.intended perdu, la connexion MCP finissait au tableau de bord
 * (14/12/2026). Le client de test ne chiffre pas les cookies : seul l'ordre de
 * la pile le révèle.
 */
class OAuthMiddlewareOrderTest extends TestCase
{
    /** @dataProvider routes */
    public function test_cookies_are_decrypted_before_the_session_starts(string $name)
    {
        $router = $this->app['router'];
        $route = $router->getRoutes()->getByName($name);
        $this->assertNotNull($route, "Route $name introuvable");

        $stack = array_map(function ($m) {
            return is_string($m) ? explode(':', $m)[0] : get_class($m);
        }, $router->gatherRouteMiddleware($route));

        $encrypt = array_search(EncryptCookies::class, $stack, true);
        $session = array_search(StartSession::class, $stack, true);

        $this->assertNotFalse($encrypt);
        $this->assertNotFalse($session);
        $this->assertLessThan($session, $encrypt, implode(' > ', $stack));
    }

    public function routes(): array
    {
        return [
            ['passport.authorizations.authorize'],
            ['passport.authorizations.approve'],
            ['passport.authorizations.deny'],
        ];
    }
}
