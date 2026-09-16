<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\API\MobileStatisticsController;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Purchase;
use App\Models\User;
use App\Services\Statistics\CurrentCampaign;
use App\Services\Statistics\KpiStatisticsWarmer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Rafraîchissement de fond de l'écran KPI (kpi:warm-statistics).
 *
 * Le contrat : une vue consultée est recalculée en tâche de fond avec le code
 * même de l'écran, donc servie depuis le cache avec EXACTEMENT les chiffres
 * qu'un calcul à la demande aurait donnés ; et seules les vues encore
 * consultées sont recalculées.
 */
class MobileStatisticsWarmTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['kpi_statistics.warm.enabled' => true]);
        Carbon::setTestNow(Carbon::parse('2026-09-14 10:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function statistics(array $params): array
    {
        return (new MobileStatisticsController())
            ->index(Request::create('/api/v1/mobile-statistics', 'GET', $params))
            ->getData(true);
    }

    private function registry(): array
    {
        return Cache::get(KpiStatisticsWarmer::REGISTRY_KEY, []);
    }

    public function test_ouvrir_l_ecran_sans_filtre_inscrit_aussi_les_onglets_fixes(): void
    {
        $this->statistics(['period' => 'today']);

        $campaignStart = CurrentCampaign::startDate()->format('Y-m-d');
        $this->assertEqualsCanonicalizing([
            'mobile_statistics_today', 'mobile_statistics_yesterday', 'mobile_statistics_last_week',
            'mobile_statistics_last_month', "mobile_statistics_campaign_start_{$campaignStart}", 'mobile_statistics_mid_campaign',
        ], array_keys($this->registry()));
    }

    public function test_une_vue_filtree_n_inscrit_qu_elle_meme(): void
    {
        $delegation = Delegation::factory()->create();

        $this->statistics(['period' => 'last_month', 'delegation_id' => $delegation->id]);

        $this->assertSame(["mobile_statistics_last_month_delegation_{$delegation->id}"], array_keys($this->registry()));
    }

    public function test_la_vue_rafraichie_donne_les_memes_chiffres_que_le_calcul_a_la_demande(): void
    {
        $coop = Agribusiness::factory()->create();
        $user = User::factory()->coop($coop)->create();
        Purchase::factory()->count(3)->byUser($user)->create(['created_at' => '2026-09-05 09:00:00', 'amount_push' => 1500]);
        Purchase::factory()->byUser($user)->create(['created_at' => '2026-09-14 08:00:00', 'amount_push' => 0]);

        // Période personnalisée + filtre coopératives : les paramètres doivent
        // faire l'aller-retour registre → recalcul sans rien perdre.
        $params = [
            'period' => 'custom', 'start_date' => '2026-09-01', 'end_date' => '2026-09-14',
            'cooperative_codes' => json_encode([$coop->reference]),
        ];

        $aLaDemande = $this->statistics($params);
        $this->assertFalse($aLaDemande['from_cache']);
        $this->assertSame(4, $aLaDemande['data']['purchases']['total_count']);

        // Le cache de la vue disparaît ; le registre, lui, reste.
        $registry = $this->registry();
        Cache::flush();
        Cache::put(KpiStatisticsWarmer::REGISTRY_KEY, $registry, 3600);

        Carbon::setTestNow(Carbon::parse('2026-09-14 10:01:00'));
        $this->assertSame(0, Artisan::call('kpi:warm-statistics'));

        $servi = $this->statistics($params);
        $this->assertTrue($servi['from_cache'], 'La vue aurait dû être servie depuis le cache rafraîchi.');
        $this->assertSame($aLaDemande['data'], $servi['data']);
    }

    public function test_seules_les_vues_echues_sont_recalculees(): void
    {
        $delegation = Delegation::factory()->create();
        $warmer = app(KpiStatisticsWarmer::class);

        $this->statistics(['period' => 'today', 'delegation_id' => $delegation->id]);
        $this->statistics(['period' => 'last_month', 'delegation_id' => $delegation->id]);

        // Toutes deux viennent d'être calculées par l'écran lui-même.
        $this->assertSame([], $warmer->refreshDue());

        // 2 minutes plus tard : « aujourd'hui » (120 s) est échu, pas « mois dernier » (300 s).
        Carbon::setTestNow(Carbon::parse('2026-09-14 10:02:00'));
        $this->assertSame(["mobile_statistics_today_delegation_{$delegation->id}"], array_keys($warmer->refreshDue()));

        // 5 minutes après le calcul initial, « mois dernier » l'est à son tour.
        Carbon::setTestNow(Carbon::parse('2026-09-14 10:05:00'));
        $this->assertContains("mobile_statistics_last_month_delegation_{$delegation->id}", array_keys($warmer->refreshDue()));
    }

    public function test_une_vue_calculee_avant_minuit_est_recalculee_des_le_passage_suivant(): void
    {
        $delegation = Delegation::factory()->create();

        Carbon::setTestNow(Carbon::parse('2026-09-13 23:59:30'));
        $this->statistics(['period' => 'yesterday', 'delegation_id' => $delegation->id]);

        // 45 s plus tard, mais un autre jour : « hier » ne désigne plus la même journée.
        Carbon::setTestNow(Carbon::parse('2026-09-14 00:00:15'));
        $this->assertSame(
            ["mobile_statistics_yesterday_delegation_{$delegation->id}"],
            array_keys(app(KpiStatisticsWarmer::class)->refreshDue())
        );
    }

    public function test_une_vue_plus_consultee_sort_du_rafraichissement(): void
    {
        $delegation = Delegation::factory()->create();
        $this->statistics(['period' => 'today', 'delegation_id' => $delegation->id]);

        Carbon::setTestNow(Carbon::parse('2026-09-14 13:00:01')); // > 3 h sans consultation

        $this->assertSame([], app(KpiStatisticsWarmer::class)->refreshDue());
        $this->assertSame([], $this->registry());
    }

    public function test_le_plafond_retire_les_vues_consultees_le_moins_recemment(): void
    {
        config(['kpi_statistics.warm.max_tracked' => 2]);
        $delegation = Delegation::factory()->create();

        foreach (['last_week', 'last_month', 'yesterday'] as $i => $period) {
            Carbon::setTestNow(Carbon::parse('2026-09-14 10:00:00')->addMinutes($i));
            $this->statistics(['period' => $period, 'delegation_id' => $delegation->id]);
        }

        $this->assertEqualsCanonicalizing([
            "mobile_statistics_last_month_delegation_{$delegation->id}",
            "mobile_statistics_yesterday_delegation_{$delegation->id}",
        ], array_keys($this->registry()));
    }

    public function test_desactive_rien_n_est_inscrit(): void
    {
        config(['kpi_statistics.warm.enabled' => false]);

        $this->statistics(['period' => 'today']);

        $this->assertSame([], $this->registry());
    }
}
