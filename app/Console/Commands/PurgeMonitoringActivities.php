<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Efface le journal monitoring_activities au-delà de la durée de conservation
 * (un an minimum), en commençant par les lignes les plus anciennes.
 *
 * POURQUOI. Au 06/11/2026 la table pèse 98 Go (8,7 M lignes, dont 61 Go de
 * JSON) pour 25 Go de mémoire SQL Server : elle chasse du cache les données
 * métier (espérance de vie des pages ~250 s) et le serveur BD reste à 90 %
 * de mémoire. Elle grossit de 1 à 1,4 M lignes par mois en campagne.
 *
 * COMMENT, sans gêner la production :
 *   - par petits lots (2 000 par défaut) : chaque DELETE reste sous le seuil
 *     d'escalade de verrous de SQL Server (~5 000), la table n'est jamais
 *     verrouillée entière et les achats continuent de s'écrire ;
 *   - par ordre d'id : les plus anciennes lignes sont en tête de la clé
 *     primaire, chaque lot est une lecture par plage, jamais un balayage ;
 *   - avec un plafond par passage (--max-rows, --max-minutes) : la base est en
 *     mode de récupération FULL, chaque ligne effacée passe par le journal de
 *     transactions (~12 Ko par ligne avec son JSON). 300 000 lignes ≈ 3,5 Go,
 *     sous les ~7,8 Go libres du journal constatés le 06/11/2026. Le
 *     rattrapage initial (~2,7 M lignes) prend donc une dizaine de nuits.
 *
 * La date limite est recalculée par la commande et ne descend jamais sous
 * un an : --days ne peut que rallonger la conservation.
 *
 * Planifiée chaque nuit dans App\Console\Kernel.
 */
class PurgeMonitoringActivities extends Command
{
    /** Conservation minimale décidée le 06/11/2026 : une campagne complète. */
    public const JOURS_MINIMUM = 365;

    protected $signature = 'monitoring-activities:purge
        {--days=365 : Conservation en jours (365 minimum)}
        {--batch=2000 : Lignes effacées par requête}
        {--max-rows=300000 : Plafond de lignes effacées par passage}
        {--max-minutes=30 : Durée maximale d\'un passage}
        {--pause=200 : Pause entre deux lots, en millisecondes}
        {--dry-run : Compte sans rien effacer}';

    protected $description = 'Efface les activités de monitoring de plus d\'un an, les plus anciennes d\'abord';

    public function handle(): int
    {
        $jours = (int) $this->option('days');
        if ($jours < self::JOURS_MINIMUM) {
            $this->error('La conservation ne peut pas descendre sous ' . self::JOURS_MINIMUM . ' jours.');
            return 1;
        }

        $lot = max(1, min((int) $this->option('batch'), 4000));
        $plafond = max(1, (int) $this->option('max-rows'));
        $finAu = now()->addMinutes(max(1, (int) $this->option('max-minutes')));
        $pause = max(0, (int) $this->option('pause'));
        $limite = now()->subDays($jours);

        if ($this->option('dry-run')) {
            $aEffacer = DB::table('monitoring_activities')->where('created_at', '<', $limite)->count();
            $this->info("{$aEffacer} activité(s) antérieure(s) au {$limite->format('d/m/Y H:i')} seraient effacées.");
            return 0;
        }

        $effacees = 0;

        while ($effacees < $plafond && now()->lt($finAu)) {
            // Les ids du prochain lot : les plus anciens, lus par la clé primaire.
            $ids = DB::table('monitoring_activities')
                ->where('created_at', '<', $limite)
                ->orderBy('id')
                ->limit(min($lot, $plafond - $effacees))
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            // Plage d'ids plutôt que whereIn : pas de liste de 2 000 paramètres
            // (SQL Server en accepte 2 100), et la condition sur la date reste
            // le garde-fou si une ligne récente s'est glissée dans la plage.
            $effacees += DB::table('monitoring_activities')
                ->whereBetween('id', [$ids->first(), $ids->last()])
                ->where('created_at', '<', $limite)
                ->delete();

            if ($pause > 0) {
                usleep($pause * 1000);
            }
        }

        $message = "{$effacees} activité(s) de monitoring antérieure(s) au {$limite->format('d/m/Y H:i')} effacée(s).";
        $this->info($message);
        Log::info('[monitoring-activities:purge] ' . $message);

        return 0;
    }
}
