<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\API\MobileStatisticsController;
use App\Models\DailyStatisticsCache;
use App\Models\Year;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Test de caractérisation de MobileStatisticsController::timeSeries()
 * (endpoint /api/v1/mobile-statistics/time-series).
 *
 * Fige deux garanties après optimisation du cache DailyStatisticsCache :
 *  - la lecture du cache journalier tient en UNE seule requête (plus de N+1) ;
 *  - les valeurs mises en cache sont restituées telles quelles dans la réponse.
 */
class MobileStatisticsTimeSeriesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_time_series_lit_le_cache_en_une_seule_requete(): void
    {
        // Le graphe part du début de la campagne principale en cours (table years).
        Year::query()->update(['type' => 'Hors test']);
        Year::factory()->create(['type' => 'Campagne principale', 'year_start_at' => '2025-10-01', 'state' => 1]);

        // Pré-remplit le cache pour tous les jours passés de la campagne
        // (delegation_id NULL = pas de filtre délégation).
        $start = Carbon::parse('2025-10-01');
        $yesterday = Carbon::now()->subDay()->startOfDay();

        $rows = [];
        for ($d = $start->copy(); $d <= $yesterday; $d->addDay()) {
            $rows[] = [
                'date' => $d->format('Y-m-d'),
                'delegation_id' => null,
                'purchases_count' => 7,
                'total_amount' => 100,
                'push_amount' => 60,
                'cash_amount' => 40,
                'unique_farmers' => 3,
                'total_rechargement' => 0,
                'pos_rechargement' => 0,
                'bank_rechargement' => 0,
                'depot_vente_push_amount' => 0,
            ];
        }
        DailyStatisticsCache::insert($rows);

        $request = Request::create('/api/v1/mobile-statistics/time-series', 'GET');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = (new MobileStatisticsController())->timeSeries($request)->getData(true);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // (1) Une seule requête touche la table de cache : lecture groupée.
        $cacheQueries = collect($queries)
            ->filter(fn ($q) => str_contains($q['query'], 'daily_statistics_cache'));
        $this->assertCount(
            1,
            $cacheQueries,
            'La lecture du cache journalier doit tenir en une seule requête (pas de N+1).'
        );

        // (2) Les valeurs cachées sont restituées telles quelles.
        $sample = collect($response['data'])->firstWhere('date', '2025-10-15');
        $this->assertNotNull($sample, 'Le jour caché attendu doit figurer dans la réponse.');
        $this->assertSame(7, $sample['purchases_count']);
        $this->assertSame(3, $sample['unique_farmers']);
    }
}
