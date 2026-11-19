<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  L'INDEX QUI MANQUAIT AUX NUMÉROS DE REÇU DE VÉRIFICATION
 * ============================================================================
 *
 * Constaté le 09/11/2026 : chaque nouveau numéro de reçu (« REP-… ») est
 * contrôlé par « SELECT TOP 1 1 FROM verified_purchases WHERE reference = ? »,
 * sans index sur « reference » : SQL Server lisait les 767 000 vérifications
 * à chaque tirage, plusieurs fois par sac scanné.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ À LIRE AVANT DE PASSER CETTE MIGRATION EN PRODUCTION
 * ----------------------------------------------------------------------------
 *
 * Production en édition Enterprise : l'index se construit EN LIGNE, sans
 * bloquer les écritures (quelques secondes sur ~770 000 lignes).
 *
 * Si un index dont « reference » est la PREMIÈRE clé existe déjà (posé à la
 * main), la migration ne le recrée pas.
 */
class AddReferenceIndexToVerifiedPurchasesTable extends Migration
{
    private const TABLE = 'verified_purchases';
    private const NAME = 'verified_purchases_reference_index';

    public function up()
    {
        if ($this->hasIndexOnReference()) {
            return;
        }

        if ($this->isSqlServer()) {
            DB::statement(
                'CREATE NONCLUSTERED INDEX ' . self::NAME . ' ON ' . self::TABLE . ' (reference)'
                . ($this->supportsOnlineIndex() ? ' WITH (ONLINE = ON, MAXDOP = 2)' : '')
            );

            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->index('reference', self::NAME);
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

    private function hasIndexOnReference(): bool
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
                AND c.name = 'reference'",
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
