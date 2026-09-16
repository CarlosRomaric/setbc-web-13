<?php

namespace App\Services\Statistics;

use App\Http\Controllers\API\MobileStatisticsController;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Garde au chaud les vues de l'écran « Statistiques KPI ».
 *
 * L'écran recalcule tout (période + période de comparaison) dès que son cache
 * de 5 minutes expire : jusqu'à 15–20 s de requêtes sur « depuis début
 * campagne ». Ici, chaque vue consultée — onglet, filtres, dates — est inscrite
 * dans un registre, puis kpi:warm-statistics la recalcule en tâche de fond avec
 * le code même du contrôleur, avant qu'elle n'expire. Mêmes chiffres, mais
 * l'écran ne les attend plus.
 *
 * Pourquoi pas une somme de jours clos + le delta du jour : les indicateurs
 * coûteux sont des comptes de producteurs DISTINCTS et la liste des producteurs
 * des top coopératives, qui ne s'additionnent pas d'un jour à l'autre ; et un
 * achat de dépôt-vente payé plus tard réécrit son montant push sur son jour
 * d'origine. Recalculer la vue entière reste exact sans rien supposer.
 */
class KpiStatisticsWarmer
{
    public const REGISTRY_KEY = 'mobile_statistics_warm_registry';

    private const LOCK_KEY = 'mobile_statistics_warm_registry_lock';

    // Une vue consultée en boucle ne réécrit le registre qu'une fois par minute.
    private const TRACK_THROTTLE_SECONDS = 60;

    // Le planificateur passe chaque minute : une vue presque échue est reprise
    // au passage plutôt qu'une minute trop tard.
    private const REFRESH_LEAD_SECONDS = 15;

    // Durée de vie laissée à une vue rafraîchie au-delà de son intervalle : si
    // la commande s'arrête, l'écran retombe sur son calcul à la demande.
    private const TTL_MARGIN_SECONDS = 300;

    /**
     * Inscrit une vue consultée. Sans filtre, inscrit aussi les onglets fixes :
     * l'écran vient de s'ouvrir, on va probablement cliquer dessus.
     * Ne lève jamais : un échec de suivi ne doit pas casser l'écran.
     */
    public function track(string $cacheKey, array $input): void
    {
        if (! config('kpi_statistics.warm.enabled')) {
            return;
        }

        try {
            $views = [$cacheKey => $this->normalize($input)];

            if (empty($input['delegation_id']) && empty($input['cooperative_codes'])) {
                foreach (config('kpi_statistics.warm.fixed_periods', []) as $period) {
                    $views[$this->cacheKeyFor(['period' => $period])] = ['period' => $period];
                }
            }

            $now = Carbon::now()->getTimestamp();
            $registry = Cache::get(self::REGISTRY_KEY, []);
            $toTouch = array_filter(
                array_keys($views),
                fn ($key) => ($registry[$key]['requested_at'] ?? 0) <= $now - self::TRACK_THROTTLE_SECONDS
            );

            if (empty($toTouch)) {
                return;
            }

            $this->updateRegistry(function (array $registry) use ($views, $now) {
                foreach ($views as $key => $params) {
                    $registry[$key] = ['params' => $params, 'requested_at' => $now];
                }

                return $registry;
            });
        } catch (\Throwable $e) {
            Log::warning('KPI : suivi de la vue pour le rafraîchissement impossible', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Recalcule les vues du registre dont le cache est absent, trop ancien ou
     * antérieur à minuit (les bornes d'« aujourd'hui », d'« hier »… ont bougé).
     * Les plus en retard passent d'abord.
     *
     * @return array<string, float|string> clé de cache => secondes de calcul, ou message d'erreur
     */
    public function refreshDue(): array
    {
        $registry = $this->updateRegistry(fn (array $registry) => $registry);

        $due = [];
        foreach ($registry as $key => $entry) {
            $interval = $this->refreshSeconds($entry['params']);
            $age = $this->ageOf($key);

            if ($age === null || $age >= $interval - self::REFRESH_LEAD_SECONDS) {
                $due[$key] = [
                    'params' => $entry['params'],
                    'interval' => $interval,
                    'overdue' => $age === null ? PHP_INT_MAX : $age - $interval,
                ];
            }
        }

        uasort($due, fn ($a, $b) => $b['overdue'] <=> $a['overdue']);

        $statistics = app(MobileStatisticsController::class);
        $results = [];

        foreach ($due as $key => $view) {
            $started = microtime(true);

            try {
                [$period, $startDate, $endDate, $delegationId, $cooperativeCodes] = $statistics->parseStatisticsParams($view['params']);
                $statistics->computeAndCache(
                    $period, $startDate, $endDate, $delegationId, $cooperativeCodes,
                    $view['interval'] + self::TTL_MARGIN_SECONDS
                );
                $results[$key] = round(microtime(true) - $started, 1);
            } catch (\Throwable $e) {
                Log::warning('KPI : rafraîchissement de la vue impossible', ['key' => $key, 'error' => $e->getMessage()]);
                $results[$key] = $e->getMessage();
            }
        }

        return $results;
    }

    /**
     * Ne garde que ce qui détermine le résultat : les dates ne comptent que
     * pour une période personnalisée, et un filtre vide vaut absence de filtre
     * (comme dans le contrôleur).
     */
    private function normalize(array $input): array
    {
        $params = ['period' => $input['period'] ?? 'today'];

        if ($params['period'] === 'custom') {
            $params['start_date'] = $input['start_date'] ?? null;
            $params['end_date'] = $input['end_date'] ?? null;
        }

        foreach (['delegation_id', 'cooperative_codes'] as $filter) {
            if (! empty($input[$filter])) {
                $params[$filter] = $input[$filter];
            }
        }

        return $params;
    }

    private function cacheKeyFor(array $params): string
    {
        $statistics = app(MobileStatisticsController::class);

        return $statistics->generateCacheKey(...$statistics->parseStatisticsParams($params));
    }

    private function refreshSeconds(array $params): int
    {
        $intervals = config('kpi_statistics.warm.refresh_seconds');

        return (int) ($intervals[$params['period'] ?? 'today'] ?? $intervals['default']);
    }

    /**
     * Âge en secondes de la vue en cache ; null si elle est absente ou calculée
     * avant minuit, donc à refaire tout de suite.
     */
    private function ageOf(string $cacheKey): ?int
    {
        $cached = Cache::get($cacheKey);

        if (! $cached || empty($cached['cached_at'])) {
            return null;
        }

        $cachedAt = Carbon::parse($cached['cached_at']);

        if ($cachedAt->lt(Carbon::today())) {
            return null;
        }

        return Carbon::now()->getTimestamp() - $cachedAt->getTimestamp();
    }

    /**
     * Lit, modifie et réécrit le registre sous verrou, en retirant les vues
     * plus consultées depuis keep_warm_seconds et celles qui dépassent le
     * plafond (les moins récemment consultées sortent).
     */
    private function updateRegistry(callable $mutate): array
    {
        $keepWarm = (int) config('kpi_statistics.warm.keep_warm_seconds');

        return Cache::lock(self::LOCK_KEY, 10)->block(3, function () use ($mutate, $keepWarm) {
            $registry = $mutate(Cache::get(self::REGISTRY_KEY, []));

            $oldest = Carbon::now()->getTimestamp() - $keepWarm;
            $registry = array_filter($registry, fn ($entry) => $entry['requested_at'] > $oldest);

            uasort($registry, fn ($a, $b) => $b['requested_at'] <=> $a['requested_at']);
            $registry = array_slice($registry, 0, (int) config('kpi_statistics.warm.max_tracked'), true);

            Cache::put(self::REGISTRY_KEY, $registry, $keepWarm);

            return $registry;
        });
    }
}
