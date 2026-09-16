<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\API\MobileStatisticsController;
use App\Models\Year;
use App\Services\Statistics\CurrentCampaign;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * L'onglet « Campagne Principale » de l'écran KPI part du début de la
 * campagne principale en cours, lu dans `years`, et non plus d'une date
 * écrite en dur.
 */
class CurrentCampaignTest extends TestCase
{
    /**
     * ⚠️ LE PRÉFIXE DES CLÉS DE CACHE, AVEC SA VERSION.
     *
     * Ces tests figent la forme LITTÉRALE des clés, parce que c'est elle qui
     * décide si un utilisateur reçoit un chiffre recalculé ou un chiffre vieux de
     * six mois (l'onglet « Campagne Principale » est mis en cache 180 jours).
     *
     * Le préfixe est repris de la constante plutôt que recopié : changer la
     * version fait alors passer TOUS ces tests d'un coup, ce qui est bien ce
     * qu'on veut — ils vérifient la FORME de la clé, pas son numéro de version.
     * Les recopier ferait de chaque correction de calcul une corvée de vingt
     * remplacements, et c'est ainsi qu'on finit par ne plus l'incrémenter.
     */
    private const PREFIXE = 'mobile_statistics_' . MobileStatisticsController::VERSION_CACHE . '_';

    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Carbon::setTestNow(Carbon::parse('2026-09-14 10:00:00'));

        // Neutralise les campagnes déjà présentes dans la base de test.
        Year::query()->update(['type' => 'Hors test']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function campaign(string $start, int $state, string $type = 'Campagne principale', ?string $name = null): Year
    {
        return Year::factory()->create([
            'type' => $type, 'name' => $name ?? "$type $start", 'year_start_at' => $start, 'state' => $state,
        ]);
    }

    public function test_part_du_debut_de_la_campagne_principale_active(): void
    {
        $this->campaign('2025-09-01', 2);
        $this->campaign('2026-09-01', 1, 'Campagne principale', 'Campagne principale 2026-2027');

        $this->assertSame('2026-09-01', CurrentCampaign::startDate()->format('Y-m-d'));
        $this->assertSame('Campagne principale 2026-2027', CurrentCampaign::main()['name']);
    }

    public function test_onglet_campagne_principale_utilise_cette_date(): void
    {
        $this->campaign('2026-09-01', 1);

        $data = (new MobileStatisticsController())
            ->index(Request::create('/api/v1/mobile-statistics', 'GET', ['period' => 'campaign_start']))
            ->getData(true)['data'];

        $this->assertSame('2026-09-01 00:00:00', $data['date_range']['start']);
        $this->assertSame('2026-09-14 23:59:59', $data['date_range']['end']);
    }

    public function test_une_nouvelle_campagne_change_la_cle_de_cache(): void
    {
        $controller = new MobileStatisticsController();
        $old = $this->campaign('2025-09-01', 1);
        $before = $controller->generateCacheKey('campaign_start', null, null, null);

        $old->update(['state' => 2]);
        $this->campaign('2026-09-01', 1);

        $this->assertNotSame($before, $controller->generateCacheKey('campaign_start', null, null, null));
        $this->assertSame(self::PREFIXE . 'campaign_start_2026-09-01', $controller->generateCacheKey('campaign_start', null, null, null));
    }

    public function test_pendant_la_campagne_intermediaire_reste_sur_la_derniere_principale(): void
    {
        // La principale est close à l'ouverture de l'intermédiaire, comme en prod.
        $this->campaign('2026-09-01', 2);
        $this->campaign('2025-09-01', 2);
        $this->campaign('2027-03-01', 1, 'Petite campagne');

        Carbon::setTestNow(Carbon::parse('2027-04-10 10:00:00'));

        $this->assertSame('2026-09-01', CurrentCampaign::startDate()->format('Y-m-d'));
    }

    public function test_une_campagne_active_pas_encore_commencee_est_ignoree(): void
    {
        $this->campaign('2025-09-01', 2);
        $this->campaign('2026-10-01', 1); // ouverte à l'avance

        $this->assertSame('2025-09-01', CurrentCampaign::startDate()->format('Y-m-d'));
    }

    public function test_une_date_de_debut_illisible_est_ignoree(): void
    {
        $this->campaign('2025-09-01', 2);
        $this->campaign('2026', 1); // année seule : Carbon la lirait comme 20:26 aujourd'hui

        $this->assertSame('2025-09-01', CurrentCampaign::startDate()->format('Y-m-d'));
    }

    public function test_sans_campagne_principale_part_d_aujourd_hui(): void
    {
        $this->campaign('2026-03-01', 1, 'Petite campagne');

        $this->assertNull(CurrentCampaign::main());
        $this->assertSame('2026-09-14', CurrentCampaign::startDate()->format('Y-m-d'));
    }
}
