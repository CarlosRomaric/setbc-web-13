<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  L'INDEX QUI MANQUAIT AU SUIVI D'UNE COOPÉRATIVE
 * ============================================================================
 *
 * Constaté le 06/11/2026 sur le serveur BD (alertes « High memory utilization »
 * en boucle) : la liste « Monitoring Activities » de la fiche Nova d'une
 * coopérative lisait 233 Go et durait 55 s par affichage. La table
 * monitoring_activities pèse 98 Go (8,7 M lignes) ; aucun index ne porte
 * agribusiness_id, et les requêtes passaient par une jointure sur « users ».
 * SQL Server parcourait toute la table, et vidait son cache au passage.
 *
 * Avec cet index et le filtre direct sur la colonne (même commit), une page de
 * 50 activités se lit dans l'index, triée par date, sans balayage.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ À LIRE AVANT DE PASSER CETTE MIGRATION EN PRODUCTION
 * ----------------------------------------------------------------------------
 *
 * Production en édition Enterprise : l'index se construit EN LIGNE, sans
 * bloquer les écritures (quelques minutes sur 8,7 M lignes). MAXDOP = 2 laisse
 * le reste du processeur aux achats. À passer de préférence le soir.
 *
 * Si un index dont agribusiness_id est la PREMIÈRE clé existe déjà (posé à la
 * main), la migration ne le recrée pas.
 */
class AddAgribusinessIndexToMonitoringActivitiesTable extends Migration
{
    private const TABLE = 'monitoring_activities';
    private const NAME = 'idx_agribusiness_date';

    public function up()
    {
        if ($this->hasIndexOnAgribusiness()) {
            return;
        }

        if ($this->isSqlServer()) {
            DB::statement(
                'CREATE NONCLUSTERED INDEX ' . self::NAME . ' ON ' . self::TABLE . ' (agribusiness_id, created_at)'
                . ($this->supportsOnlineIndex() ? ' WITH (ONLINE = ON, MAXDOP = 2)' : '')
            );

            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->index(['agribusiness_id', 'created_at'], self::NAME);
        });
    }

    public function down()
    {
        if (! $this->hasIndex(self::NAME)) {
            return;
        }

        if ($this->isSqlServer()) {
            DB::statement('DROP INDEX ' . self::NAME . ' ON ' . self::TABLE);

            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->dropIndex(self::NAME);
        });
    }

    private function hasIndexOnAgribusiness(): bool
    {
        if ($this->hasIndex(self::NAME)) {
            return true;
        }

        if (! $this->isSqlServer()) {
            return false;
        }

        return ! empty(DB::select(
            "SELECT 1
               FROM sys.index_columns ic
               JOIN sys.columns c ON c.object_id = ic.object_id AND c.column_id = ic.column_id
              WHERE ic.object_id = OBJECT_ID(?)
                AND ic.key_ordinal = 1
                AND c.name = 'agribusiness_id'",
            [self::TABLE]
        ));
    }

    /** Laravel 8 n'expose pas de « Schema::hasIndex() ». */
    private function hasIndex(string $name): bool
    {
        $connection = DB::connection();

        if ($this->isSqlServer()) {
            return ! empty($connection->select(
                'SELECT 1 FROM sys.indexes WHERE name = ? AND object_id = OBJECT_ID(?)',
                [$name, self::TABLE]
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
            [self::TABLE, $name]
        ));
    }

    /**
     * Construction en ligne : Enterprise, Developer et Evaluation
     * (EngineEdition = 3), Azure SQL Database (5), Managed Instance (8).
     */
    private function supportsOnlineIndex(): bool
    {
        $edition = DB::selectOne("SELECT CAST(SERVERPROPERTY('EngineEdition') AS int) AS edition");

        return in_array((int) $edition->edition, [3, 5, 8], true);
    }

    /** « dblib » autant que « sqlsrv » : le même SQL Server, par le pilote FreeTDS. */
    private function isSqlServer(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['sqlsrv', 'dblib'], true);
    }
}
