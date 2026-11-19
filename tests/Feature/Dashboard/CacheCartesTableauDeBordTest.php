<?php

namespace Tests\Feature\Dashboard;

use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Dashboard\DashboardKpiCache;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\GrantsPermissions;
use Tests\TestCase;

/**
 * Cartes du tableau de bord servies depuis le cache rempli par
 * dashboard:warm-kpis (09/11/2026).
 *
 * Ce qui est fixé : un profil national lit la valeur rangée, avec son heure ;
 * « ?fresh=1 » recalcule ; la commande recalcule ce que l'écran aurait
 * calculé ; une coopérative, une coopérative choisie, un paramètre et deux
 * délégations différentes ne partagent jamais une valeur.
 */
class CacheCartesTableauDeBordTest extends TestCase
{
    use DatabaseTransactions, GrantsPermissions;

    private const CARTE = '/calculate-total-purchase-weight';

    private Year $campagne;
    private Agribusiness $coop;
    private User $delegue;

    protected function setUp(): void
    {
        parent::setUp();
        config(['dashboard_kpi.enabled' => true, 'dashboard_kpi.store' => 'array']);

        $cacao = Speculation::factory()->cacao()->create();
        $this->campagne = Year::factory()->current()->forSpeculation($cacao)->create();
        $this->coop = Agribusiness::factory()->create();
        $this->delegue = User::factory()->coop($this->coop)->create(['type' => 'delegue']);
    }

    private function acheter(float $grammes): void
    {
        $achat = Purchase::factory()->byUser($this->delegue)->forYear($this->campagne)->create();
        DB::table('purchase_items')->insert([
            'id' => (string) Str::uuid(),
            'purchase_id' => $achat->id,
            'code' => (string) Str::uuid(),
            'weight' => $grammes,
            'amount' => 1000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function carte(User $user, array $session = ['speculation_id' => 'tout'], string $query = '')
    {
        return $this->actingAs($user)->withSession($session)->get(self::CARTE . $query);
    }

    public function test_un_profil_national_lit_la_valeur_rangee_avec_son_heure(): void
    {
        $admin = $this->userWithRole('ADMINISTRATEUR');
        $this->acheter(5000);

        $premier = $this->carte($admin);
        $premier->assertOk();
        $this->assertEquals(5, $premier->json('result'));
        $this->assertNotNull($premier->headers->get(DashboardKpiCache::HEADER));

        $this->acheter(2000);

        $second = $this->carte($admin);
        $this->assertEquals(5, $second->json('result'), 'valeur servie depuis le cache');
        $this->assertSame($premier->headers->get(DashboardKpiCache::HEADER), $second->headers->get(DashboardKpiCache::HEADER));

        $this->assertEquals(7, $this->carte($admin, ['speculation_id' => 'tout'], '?fresh=1')->json('result'));
        $this->assertEquals(7, $this->carte($admin)->json('result'), '« Actualiser » range la nouvelle valeur');
    }

    public function test_deux_administrateurs_partagent_la_valeur(): void
    {
        $this->acheter(5000);
        $this->carte($this->userWithRole('ADMINISTRATEUR'));
        $this->acheter(2000);

        $this->assertEquals(5, $this->carte($this->userWithRole('ADMINISTRATEUR'))->json('result'));
    }

    public function test_un_profil_cooperative_reste_calcule_a_la_demande(): void
    {
        $gestionnaire = User::factory()->coop($this->coop)->create(['type' => 'COOPERATIVE']);
        $this->acheter(5000);

        $premier = $this->carte($gestionnaire);
        $this->assertEquals(5, $premier->json('result'));
        $this->assertNull($premier->headers->get(DashboardKpiCache::HEADER));

        $this->acheter(2000);
        $this->assertEquals(7, $this->carte($gestionnaire)->json('result'));
    }

    public function test_une_cooperative_choisie_ou_un_parametre_ne_passe_pas_par_le_cache(): void
    {
        $admin = $this->userWithRole('ADMINISTRATEUR');
        $this->acheter(5000);

        $choisie = $this->carte($admin, ['speculation_id' => 'tout', 'agribusiness_id' => $this->coop->id]);
        $this->assertNull($choisie->headers->get(DashboardKpiCache::HEADER));

        $parametre = $this->actingAs($admin)->withSession(['speculation_id' => 'tout'])
            ->get('/calculate-total-purchases?agribusiness_id=' . $this->coop->id);
        $this->assertNull($parametre->headers->get(DashboardKpiCache::HEADER));
    }

    public function test_le_produit_choisi_fait_partie_de_la_cle(): void
    {
        $admin = $this->userWithRole('ADMINISTRATEUR');
        $this->acheter(5000);
        $this->carte($admin, ['speculation_id' => 'tout']);
        $this->acheter(2000);

        $this->assertEquals(7, $this->carte($admin, ['speculation_id' => $this->campagne->speculation_id])->json('result'));
    }

    public function test_deux_delegations_ne_partagent_pas_leur_valeur(): void
    {
        $cache = app(DashboardKpiCache::class);
        $a = User::factory()->create(['type' => 'DELEGATION', 'delegation_id' => 1, 'agribusiness_id' => null]);
        $b = User::factory()->create(['type' => 'DELEGATION', 'delegation_id' => 2, 'agribusiness_id' => null]);
        $session = app('session')->driver('array');

        $this->assertNotNull($cache->vueDe($a, $session));
        $this->assertNotSame(
            $cache->cleDeVue($cache->vueDe($a, $session)),
            $cache->cleDeVue($cache->vueDe($b, $session))
        );
    }

    public function test_la_commande_recalcule_les_vues_consultees(): void
    {
        $admin = $this->userWithRole('ADMINISTRATEUR');
        $this->acheter(5000);
        $this->carte($admin);
        $this->acheter(2000);

        // Ce que la requête laisse derrière elle ne doit pas aider la commande.
        Auth::forgetGuards();
        app('session')->driver()->flush();

        $this->artisan('dashboard:warm-kpis')->assertExitCode(0);

        $apres = $this->carte($admin);
        $this->assertEquals(7, $apres->json('result'));
        $this->assertNotNull($apres->headers->get(DashboardKpiCache::HEADER));

        // Toutes les cartes de l'écran ont été calculées, pas seulement celle-ci.
        // Une carte absente du cache doit être une carte qui échoue AUSSI en
        // direct pour ce profil (une erreur n'est jamais rangée).
        $cache = app(DashboardKpiCache::class);
        $vue = ['profil' => $cache->profilDe($admin), 'session' => ['speculation_id' => 'tout']];
        foreach ($cache->chemins() as $chemin) {
            if (is_null($cache->lire($vue, $chemin))) {
                $direct = $this->actingAs($admin)->withSession(['speculation_id' => 'tout'])->get($chemin . '?fresh=1');
                $this->assertNotSame(200, $direct->getStatusCode(), "$chemin répond en direct mais n'a pas été réchauffée");
            }
        }
    }

    public function test_coupe_circuit(): void
    {
        config(['dashboard_kpi.enabled' => false]);
        $admin = $this->userWithRole('ADMINISTRATEUR');
        $this->acheter(5000);

        $this->assertNull($this->carte($admin)->headers->get(DashboardKpiCache::HEADER));
        $this->acheter(2000);
        $this->assertEquals(7, $this->carte($admin)->json('result'));
    }
}
