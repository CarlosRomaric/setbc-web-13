<?php

namespace Tests\Feature\Dashboard;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Cache court des cartes du tableau de bord (App\Http\Middleware\CacheStatsResponse).
 *
 * Règles figées :
 *  - la même demande du même utilisateur, dans la même situation, est servie
 *    depuis le cache pendant « cache.stats_ttl » secondes (60 par défaut) ;
 *  - la clé sépare les UTILISATEURS, les PARAMÈTRES de l'adresse et les valeurs
 *    de SESSION lues par les calculs (produit, campagne, coopérative consultée) :
 *    une réponse gardée n'est jamais servie à une autre situation ;
 *  - une réponse autre que 200 n'est jamais gardée ;
 *  - stats_ttl = 0 coupe le cache ;
 *  - le middleware est posé sur les 28 routes des cartes, et pas ailleurs.
 *
 * Les règles du middleware sont testées sur une route de test qui COMPTE ses
 * appels : c'est la façon la plus directe de savoir si le calcul a été refait
 * ou si la réponse vient du cache.
 */
class StatsResponseCacheTest extends TestCase
{
    use DatabaseTransactions;

    /** Nombre de fois où la route de test a réellement calculé sa réponse. */
    private static int $appels = 0;

    /** Code HTTP que la route de test renverra. */
    private static int $statut = 200;

    protected function setUp(): void
    {
        parent::setUp();

        self::$appels = 0;
        self::$statut = 200;

        Route::middleware(['web', 'auth', 'stats.cache'])->get('/_test/stats-cache', function () {
            self::$appels++;

            return response()->json(['calcul' => self::$appels], self::$statut);
        });
    }

    public function test_la_meme_demande_est_servie_depuis_le_cache(): void
    {
        $this->actingAs(User::factory()->create());

        $premiere = $this->get('/_test/stats-cache');
        $seconde = $this->get('/_test/stats-cache');

        $premiere->assertOk()->assertHeader('X-Stats-Cache', 'MISS');
        $seconde->assertOk()->assertHeader('X-Stats-Cache', 'HIT');

        // Même texte, au caractère près, et un seul calcul réel.
        $this->assertSame($premiere->getContent(), $seconde->getContent());
        $this->assertSame(1, self::$appels);
    }

    /**
     * ⚠️ LA RÈGLE DE SÉCURITÉ : deux utilisateurs ne partagent jamais une réponse.
     * Le périmètre (coopérative, délégation, national) dépend de l'utilisateur ;
     * partager le cache ferait voir les chiffres d'une coopérative à une autre.
     */
    public function test_deux_utilisateurs_ne_partagent_pas_une_reponse(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/_test/stats-cache')->assertJson(['calcul' => 1]);

        $this->actingAs(User::factory()->create());
        $this->get('/_test/stats-cache')
            ->assertHeader('X-Stats-Cache', 'MISS')
            ->assertJson(['calcul' => 2]);
    }

    /** Changer de produit, de campagne ou de coopérative consultée refait le calcul. */
    public function test_les_valeurs_de_session_font_partie_de_la_cle(): void
    {
        $this->actingAs(User::factory()->create());

        $situations = [
            ['speculation_id' => 'tout'],
            ['speculation_id' => 'cacao-id'],
            ['speculation_id' => 'cacao-id', 'year_id' => 'campagne-2026'],
            ['speculation_id' => 'cacao-id', 'year_id' => 'campagne-2026', 'agribusiness_id' => 'coop-1'],
        ];

        foreach ($situations as $i => $session) {
            $this->withSession($session)
                ->get('/_test/stats-cache')
                ->assertHeader('X-Stats-Cache', 'MISS')
                ->assertJson(['calcul' => $i + 1]);
        }

        $this->assertSame(count($situations), self::$appels);
    }

    /** ?agribusiness_id=… change le chiffre : il fait donc partie de la clé. */
    public function test_les_parametres_de_l_adresse_font_partie_de_la_cle(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/_test/stats-cache?agribusiness_id=coop-1')->assertJson(['calcul' => 1]);
        $this->get('/_test/stats-cache?agribusiness_id=coop-2')->assertJson(['calcul' => 2]);
        $this->get('/_test/stats-cache?agribusiness_id=coop-1')->assertHeader('X-Stats-Cache', 'HIT');
    }

    /** Une erreur passagère ne doit pas rester affichée pendant toute la durée du cache. */
    public function test_une_reponse_en_erreur_n_est_pas_gardee(): void
    {
        $this->actingAs(User::factory()->create());

        self::$statut = 500;
        $this->get('/_test/stats-cache')->assertStatus(500);

        self::$statut = 200;
        $this->get('/_test/stats-cache')
            ->assertOk()
            ->assertHeader('X-Stats-Cache', 'MISS')
            ->assertJson(['calcul' => 2]);
    }

    public function test_la_reponse_expire_apres_la_duree_configuree(): void
    {
        config(['cache.stats_ttl' => 60]);
        $this->actingAs(User::factory()->create());

        $this->get('/_test/stats-cache')->assertJson(['calcul' => 1]);

        $this->travel(59)->seconds();
        $this->get('/_test/stats-cache')->assertHeader('X-Stats-Cache', 'HIT');

        $this->travel(2)->seconds();
        $this->get('/_test/stats-cache')
            ->assertHeader('X-Stats-Cache', 'MISS')
            ->assertJson(['calcul' => 2]);
    }

    /** STATS_CACHE_TTL=0 : l'interrupteur pour couper le cache sans toucher au code. */
    public function test_une_duree_de_zero_coupe_le_cache(): void
    {
        config(['cache.stats_ttl' => 0]);
        $this->actingAs(User::factory()->create());

        $this->get('/_test/stats-cache')->assertHeaderMissing('X-Stats-Cache');
        $this->get('/_test/stats-cache')->assertHeaderMissing('X-Stats-Cache');

        $this->assertSame(2, self::$appels);
    }

    /**
     * Le middleware est posé sur les 28 routes des cartes du tableau de bord,
     * et sur elles seulement : la route de diagnostic, consultée pour enquêter,
     * doit toujours montrer l'état réel de la base.
     */
    public function test_le_cache_est_pose_sur_les_28_routes_des_cartes(): void
    {
        // middleware() et non gatherMiddleware() : ce dernier instancie le
        // contrôleur, dont le constructeur exige une campagne en base.
        $avecCache = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('stats.cache', $route->middleware(), true))
            ->reject(fn ($route) => $route->uri() === '_test/stats-cache')
            ->map(fn ($route) => $route->uri())
            ->values();

        $this->assertCount(28, $avecCache, 'Routes en cache : ' . $avecCache->implode(', '));
        $this->assertContains('calculate-total-purchases-day', $avecCache);
        $this->assertContains('purchase-stats/{year}', $avecCache);
        $this->assertNotContains('diagnostic/shared-bag-codes', $avecCache);
    }
}
