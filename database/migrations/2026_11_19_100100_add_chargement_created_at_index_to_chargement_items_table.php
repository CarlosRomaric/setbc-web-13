<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LE DERNIER SCAN D'UN CHARGEMENT, LU DANS L'INDEX
 * ============================================================================
 *
 * chargement:statut (toutes les 3 min) cherche le dernier scan de chaque
 * chargement « Démarré » : MAX(created_at) FROM chargement_items WHERE
 * chargement_id = ?. Le seul index utilisable, sur chargement_id, ne porte pas
 * created_at : plan relevé en prod le 19/11/2026, ~550 recherches dans la table
 * (7,8 M lignes) par chargement, pour chaque passage.
 *
 * Avec (chargement_id, created_at), le dernier scan est la dernière entrée de
 * l'index pour ce chargement : une seule lecture.
 *
 * L'index existant sur chargement_id seul (chargement_items_chargement_id_foreign)
 * est conservé : il est nommé d'après la clé étrangère et d'autres requêtes
 * peuvent s'en servir ; le retirer est une décision à part.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ À LIRE AVANT DE PASSER CETTE MIGRATION EN PRODUCTION
 * ----------------------------------------------------------------------------
 *
 * Production en édition Enterprise : l'index se construit EN LIGNE, sans
 * bloquer les écritures, mais il y a 7,8 M lignes (quelques minutes, MAXDOP = 2
 * pour laisser le processeur aux achats). À passer le soir, hors chargements.
 *
 * Si un index qui commence par (chargement_id, created_at) existe déjà (posé à
 * la main), la migration ne le recrée pas.
 */
class AddChargementCreatedAtIndexToChargementItemsTable extends Migration
{
    private const TABLE = 'chargement_items';
    private const NAME = 'chargement_items_chargement_id_created_at_index';

    public function up()
    {
        if ($this->hasIndexOnChargementAndDate()) {
            return;
        }

        if ($this->isSqlServer()) {
            DB::statement(
                'CREATE NONCLUSTERED INDEX ' . self::NAME . ' ON ' . self::TABLE . ' (chargement_id, created_at)'
                . ($this->supportsOnlineIndex() ? ' WITH (ONLINE = ON, MAXDOP = 2)' : '')
            );

            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->index(['chargement_id', 'created_at'], self::NAME);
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

    /**
     * Les deux premières clés doivent être chargement_id puis created_at :
     * l'index de la clé étrangère (chargement_id seul) ne compte pas.
     */
    private function hasIndexOnChargementAndDate(): bool
    {
        if ($this->hasIndex(self::NAME)) {
            return true;
        }

        if (! $this->isSqlServer()) {
            return false;
        }

        return ! empty(DB::select(
            "SELECT 1
               FROM sys.index_columns ic1
               JOIN sys.columns c1 ON c1.object_id = ic1.object_id AND c1.column_id = ic1.column_id
               JOIN sys.index_columns ic2 ON ic2.object_id = ic1.object_id AND ic2.index_id = ic1.index_id AND ic2.key_ordinal = 2
               JOIN sys.columns c2 ON c2.object_id = ic2.object_id AND c2.column_id = ic2.column_id
              WHERE ic1.object_id = OBJECT_ID(?)
                AND ic1.key_ordinal = 1
                AND c1.name = 'chargement_id'
                AND c2.name = 'created_at'",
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
