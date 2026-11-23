<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  L'INDEX QUI MANQUAIT AU STATUT DES CHARGEMENTS
 * ============================================================================
 *
 * Constaté le 19/11/2026 : chargement:statut (toutes les 3 min) cherche les
 * chargements « Démarré », sans index sur « status ». Son UPDATE global posait
 * un verrou U sur chacune des 16 000 lignes : la moindre ligne tenue par une
 * autre transaction l'arrêtait 3 à 5 min, et tout ce qui touche chargements
 * (scans, pauses des TPE, création au BO) gelait derrière lui.
 *
 * La commande ne fait plus d'UPDATE global (même série de correctifs). Cet
 * index lui permet en plus de lire les ~50 chargements « Démarré » sans
 * parcourir la table.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ À LIRE AVANT DE PASSER CETTE MIGRATION EN PRODUCTION
 * ----------------------------------------------------------------------------
 *
 * Production en édition Enterprise : l'index se construit EN LIGNE, sans
 * bloquer les écritures (une seconde sur ~16 000 lignes).
 *
 * Si un index dont « status » est la PREMIÈRE clé existe déjà (posé à la
 * main), la migration ne le recrée pas.
 */
class AddStatusIndexToChargementsTable extends Migration
{
    private const TABLE = 'chargements';
    private const NAME = 'chargements_status_index';

    public function up()
    {
        if ($this->hasIndexOnStatus()) {
            return;
        }

        if ($this->isSqlServer()) {
            DB::statement(
                'CREATE NONCLUSTERED INDEX ' . self::NAME . ' ON ' . self::TABLE . ' (status)'
                . ($this->supportsOnlineIndex() ? ' WITH (ONLINE = ON, MAXDOP = 2)' : '')
            );

            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->index('status', self::NAME);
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

    private function hasIndexOnStatus(): bool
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
                AND c.name = 'status'",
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
