<?php

namespace App\Console\Commands;

use App\Services\Statistics\KpiStatisticsWarmer;
use Illuminate\Console\Command;

/**
 * Recalcule en tâche de fond les vues de l'écran « Statistiques KPI »
 * consultées récemment, avant que leur cache n'expire : l'écran les sert
 * alors directement depuis le cache. Voir KpiStatisticsWarmer et
 * config/kpi_statistics.php.
 */
class WarmKpiStatistics extends Command
{
    protected $signature = 'kpi:warm-statistics';

    protected $description = 'Rafraîchit en tâche de fond le cache des vues KPI consultées récemment';

    public function handle(KpiStatisticsWarmer $warmer)
    {
        if (! config('kpi_statistics.warm.enabled')) {
            $this->info('Rafraîchissement KPI désactivé (KPI_STATISTICS_WARM).');

            return 0;
        }

        $results = $warmer->refreshDue();

        if (empty($results)) {
            $this->info('Aucune vue à rafraîchir.');

            return 0;
        }

        foreach ($results as $key => $result) {
            is_float($result)
                ? $this->line(sprintf('%-70s %6.1f s', $key, $result))
                : $this->error("$key : $result");
        }

        return 0;
    }
}
