<?php

namespace App\Actions;

use App\Models\Year;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  RECALCUL DES QUOTAS PRODUCTEURS D'UNE CAMPAGNE, EN DEUX REQUÊTES
 * ============================================================================
 *
 *   quota = rendement de la campagne × surface totale des parcelles × 1,05
 *
 * Remplace l'ancienne boucle de EditYear::save() :
 *
 *   foreach (Farmer::all() as $farmer)          -> 1,15 M modèles en mémoire
 *       foreach ($farmer->plot as $plot)        -> 1 requête par producteur
 *       $quota_farmer->save();                  -> 1 INSERT par producteur
 *
 * soit plus de 2 millions d'allers-retours, qui n'allaient jamais au bout.
 *
 * Ici, tout le calcul est fait par la base :
 *
 *   1. DELETE  des quotas de la campagne ;
 *   2. INSERT … SELECT … GROUP BY farmer_id, qui part de `plots` (indexé sur
 *      farmer_id) au lieu de `farmers`.
 *
 * Les deux dans une transaction : si l'INSERT échoue, les anciens quotas sont
 * conservés (l'ancien code les perdait).
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ DIFFÉRENCE VOLONTAIRE AVEC L'ANCIENNE BOUCLE
 * ----------------------------------------------------------------------------
 *
 * L'ancienne boucle écrivait aussi une ligne quota = 0 pour chaque producteur
 * SANS parcelle, soit plus d'un million de lignes inutiles. On ne les écrit
 * plus. Les lecteurs n'y voient aucune différence :
 *   - YearController::achat_attendue() et YearExporter font des SOMMES ;
 *   - DashboardController lit « ->first()->quota ?? 0 », qui vaut déjà 0
 *     quand la ligne n'existe pas.
 */
class RecalculerQuotasCampagne
{
    /** Majoration historique appliquée au rendement × surface. */
    public const MAJORATION = 1.05;

    /**
     * @return int nombre de quotas écrits
     */
    public function handle(Year $year): int
    {
        $maintenant = now()->format($this->formatDate());

        return DB::transaction(function () use ($year, $maintenant) {
            DB::table('quota_farmers')->where('year_id', $year->id)->delete();

            // id, year_id et dates sont passés en paramètres liés : aucune
            // valeur n'est concaténée dans le SQL.
            DB::insert(
                'INSERT INTO quota_farmers (id, quota, farmer_id, year_id, created_at, updated_at)
                 SELECT ' . $this->uuidSql() . ',
                        ROUND(? * SUM(plots.area) * ?, 2),
                        plots.farmer_id,
                        ?, ?, ?
                 FROM plots
                 GROUP BY plots.farmer_id',
                [(float) $year->yield, self::MAJORATION, (string) $year->id, $maintenant, $maintenant]
            );

            return DB::table('quota_farmers')->where('year_id', $year->id)->count();
        });
    }

    /** Génération d'UUID côté base, une par ligne insérée. */
    private function uuidSql(): string
    {
        switch (DB::connection()->getDriverName()) {
            case 'sqlsrv':
                return 'LOWER(CONVERT(NVARCHAR(36), NEWID()))';
            case 'mysql':
                return 'UUID()';
            default:
                throw new \RuntimeException(
                    'RecalculerQuotasCampagne : pilote ' . DB::connection()->getDriverName() . ' non pris en charge.'
                );
        }
    }

    /** Même format de date que App\Models\Model::serializeDate(). */
    private function formatDate(): string
    {
        return DB::connection()->getDriverName() === 'mysql' ? 'Y-m-d H:i:s' : 'Ymd H:i';
    }
}
