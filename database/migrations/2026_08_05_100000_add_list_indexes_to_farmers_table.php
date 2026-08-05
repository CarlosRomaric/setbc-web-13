<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LES DEUX INDEX QUI MANQUAIENT À LA LISTE DES PRODUCTEURS
 * ============================================================================
 *
 * ⚠️ PLUS D'UN MILLION DE PRODUCTEURS EN PRODUCTION (SQL Server).
 *
 * ----------------------------------------------------------------------------
 *  CE QUI SE PASSAIT, ET QUI NE SE VOYAIT PAS EN LOCAL
 * ----------------------------------------------------------------------------
 *
 * L'écran trie toujours par « farmers.created_at DESC » — c'est ce qui met les
 * derniers producteurs enregistrés en tête, et c'est nécessaire : sans tri
 * explicite, la pagination peut montrer deux fois la même ligne.
 *
 * Or AUCUN index ne portait cette colonne. Pour afficher 25 lignes, la base
 * n'avait donc qu'une façon de procéder : LIRE LA TABLE ENTIÈRE, la TRIER en
 * mémoire, et jeter tout sauf 25 lignes. À chaque ouverture de l'écran, à chaque
 * changement de page, à chaque frappe dans la recherche.
 *
 * Mesuré sur la base de développement (246 000 producteurs) :
 *
 *     EXPLAIN -> type=ALL, key=AUCUN, rows=246302, Extra=Using filesort
 *     page 1 : 348 ms — pour 25 lignes
 *
 * « type=ALL » et « key=AUCUN » veulent dire exactement cela : aucun index
 * utilisé, tout est lu. Et ce coût ne dépend pas de la page demandée : la page 40
 * refait le même travail complet.
 *
 * En production, la table est QUATRE FOIS plus grosse.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI DEUX INDEX ET PAS UN
 * ----------------------------------------------------------------------------
 *
 * 1. (created_at) sert le cas « aucun filtre » : développeur, administrateur,
 *    et la première ouverture de l'écran par n'importe qui. La base parcourt
 *    l'index à l'envers, prend les 25 premières entrées et s'arrête là.
 *
 * 2. (agribusiness_id, created_at) sert le cas « filtré par coopérative » : le
 *    critère du panneau avancé, et la recherche générale qui résout les
 *    coopératives correspondantes puis filtre sur cette clé. L'ordre des colonnes
 *    n'est pas indifférent — on filtre sur la première, on trie sur la seconde ;
 *    l'inverse ne servirait à rien.
 *
 *    Cet index rend inutile un index sur « agribusiness_id » seul : une base sait
 *    se servir des premières colonnes d'un index composite. Un index de plus
 *    n'accélérerait rien et ralentirait chaque écriture.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ À LIRE AVANT DE PASSER CETTE MIGRATION EN PRODUCTION
 * ----------------------------------------------------------------------------
 *
 * Créer un index sur une table d'un million de lignes n'est pas instantané et
 * VERROUILLE la table pendant l'opération (SQL Server ne construit un index en
 * ligne qu'en édition Enterprise, via WITH (ONLINE = ON)). Sur cette volumétrie,
 * compter quelques minutes pendant lesquelles les écritures sur « farmers »
 * attendent — donc les enregistrements de producteurs depuis le terrain.
 *
 * À passer en fenêtre de maintenance, pas un jour de collecte.
 */
class AddListIndexesToFarmersTable extends Migration
{
    public function up()
    {
        Schema::table('farmers', function (Blueprint $table) {
            if (! $this->hasIndex('farmers_created_at_index')) {
                $table->index('created_at', 'farmers_created_at_index');
            }

            if (! $this->hasIndex('farmers_agribusiness_created_at_index')) {
                $table->index(
                    ['agribusiness_id', 'created_at'],
                    'farmers_agribusiness_created_at_index'
                );
            }
        });
    }

    public function down()
    {
        Schema::table('farmers', function (Blueprint $table) {
            if ($this->hasIndex('farmers_created_at_index')) {
                $table->dropIndex('farmers_created_at_index');
            }

            if ($this->hasIndex('farmers_agribusiness_created_at_index')) {
                $table->dropIndex('farmers_agribusiness_created_at_index');
            }
        });
    }

    /**
     * L'index existe-t-il déjà ?
     *
     * Nécessaire parce que les bases ne sont pas dans le même état : la
     * production a pu recevoir un index posé à la main lors d'un incident. Sans
     * cette vérification, la migration échouerait là et nulle part ailleurs —
     * c'est-à-dire à l'endroit le plus coûteux à diagnostiquer.
     *
     * Laravel 8 n'expose pas de « Schema::hasIndex() » : on interroge donc le
     * catalogue de chaque moteur.
     */
    private function hasIndex(string $name): bool
    {
        $connection = DB::connection();

        if (in_array($connection->getDriverName(), ['sqlsrv', 'dblib'], true)) {
            return ! empty($connection->select(
                "SELECT 1 FROM sys.indexes WHERE name = ? AND object_id = OBJECT_ID('farmers')",
                [$name]
            ));
        }

        if ($connection->getDriverName() === 'sqlite') {
            return ! empty($connection->select(
                "SELECT 1 FROM sqlite_master WHERE type = 'index' AND name = ?",
                [$name]
            ));
        }

        return ! empty($connection->select(
            'SELECT 1 FROM information_schema.statistics
              WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?',
            ['farmers', $name]
        ));
    }
}
