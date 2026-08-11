<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  L'INDEX DU NOUVEAU CRITÈRE DE RECHERCHE « DÉPARTEMENT »
 * ============================================================================
 *
 * ⚠️ PLUS DE 2 MILLIONS DE PRODUCTEURS EN PRODUCTION (SQL Server).
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CET INDEX N'EST PAS OPTIONNEL
 * ----------------------------------------------------------------------------
 *
 * Le critère « Département » filtre `farmers.departement`, une colonne qui ne
 * portait AUCUN index. Sans celui-ci, chaque recherche par département lit la
 * table entière — le même défaut que le tri de la liste, corrigé la semaine
 * dernière, et pour la même raison.
 *
 * La colonne est très renseignée (247 864 lignes sur 248 034 en base de
 * développement, soit 99,9 %) et compte 88 valeurs distinctes. Une valeur
 * couvre donc en moyenne un peu plus de 1 % de la table : c'est assez sélectif
 * pour qu'un index serve, et bien trop peu pour qu'un balayage soit acceptable.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI (departement, created_at) ET NON (departement) SEUL
 * ----------------------------------------------------------------------------
 *
 * L'écran filtre sur le département PUIS trie sur `created_at`. Un index
 * composite dans cet ordre — d'abord la colonne filtrée, ensuite celle du tri —
 * permet à la base de faire les deux en une seule lecture. L'ordre inverse ne
 * servirait à rien.
 *
 * C'est exactement le même patron que `farmers_agribusiness_created_at_index`,
 * posé pour le filtre coopérative. Un index sur `departement` seul serait
 * redondant : une base sait se servir des premières colonnes d'un composite.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ À LIRE AVANT DE PASSER CETTE MIGRATION EN PRODUCTION
 * ----------------------------------------------------------------------------
 *
 * Créer un index sur une table de plusieurs millions de lignes VERROUILLE la
 * table le temps de l'opération (SQL Server ne construit un index en ligne
 * qu'en édition Enterprise). Les enregistrements de producteurs depuis le
 * terrain attendront pendant ce temps.
 *
 * À passer en fenêtre de maintenance, hors jour de collecte — et si possible
 * dans la MÊME fenêtre que la migration `2026_08_05_100000` (index de tri),
 * pour ne verrouiller la table qu'une fois au lieu de deux.
 */
class AddDepartementIndexToFarmersTable extends Migration
{
    private const INDEX = 'farmers_departement_created_at_index';

    public function up()
    {
        if ($this->hasIndex(self::INDEX)) {
            return;
        }

        Schema::table('farmers', function (Blueprint $table) {
            $table->index(['departement', 'created_at'], self::INDEX);
        });
    }

    public function down()
    {
        if (! $this->hasIndex(self::INDEX)) {
            return;
        }

        Schema::table('farmers', function (Blueprint $table) {
            $table->dropIndex(self::INDEX);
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
