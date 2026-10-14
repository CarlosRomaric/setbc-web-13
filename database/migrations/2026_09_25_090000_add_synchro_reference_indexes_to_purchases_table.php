<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LES DEUX INDEX QUI MANQUAIENT À L'ENREGISTREMENT DES ACHATS
 * ============================================================================
 *
 * Constaté le 25/09/2026 dans le journal des requêtes lentes de PHP-FPM : les
 * « POST /api/v1/purchase/store » attendent plus de 30 s sur l'INSERT de
 * l'achat, pendant que la base porte 19 index sur « purchases »… mais AUCUN
 * sur les deux colonnes que CHAQUE synchronisation d'achat interroge.
 *
 * ----------------------------------------------------------------------------
 *  LES REQUÊTES EN CAUSE
 * ----------------------------------------------------------------------------
 *
 * À chaque achat reçu du mobile (PurchaseController::store, storeFromSms,
 * DepotventeController, PurchaseSmsController, PaiementController) :
 *
 *     SELECT TOP 1 * FROM purchases WHERE reference_synchro = ?   (2 à 3 fois)
 *     SELECT 1 FROM purchases WHERE reference = ? OR setbc_reference = ?
 *
 * La première n'a pas d'index : SQL Server lit les 400 000 achats. La
 * seconde en a un sur « reference », mais à cause du OR elle lit la table
 * entière tant que « setbc_reference » n'est pas indexée elle aussi (même
 * mécanisme que 2026_09_14_100000_add_other_phone_index_to_farmers_table).
 *
 * Sans lecture en instantané (READ_COMMITTED_SNAPSHOT désactivé), chacune de
 * ces lectures pose des verrous partagés sur tout ce qu'elle parcourt et
 * attend ceux des autres synchronisations en cours. C'est la matière première
 * des interblocages « select top 1 * from purchases where reference_synchro »
 * relevés le 18/09/2026, et de la file d'attente qui sature PHP-FPM.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ À LIRE AVANT DE PASSER CETTE MIGRATION EN PRODUCTION
 * ----------------------------------------------------------------------------
 *
 * La production est en édition Enterprise (vérifié le 25/09/2026) : les index
 * se construisent EN LIGNE, sans bloquer les écritures. Sur une autre édition
 * la construction serait hors ligne, et les enregistrements d'achats
 * attendraient quelques secondes : à passer le soir dans ce cas.
 *
 * Si un index a déjà été posé à la main (même nom, ou tout index dont la
 * colonne est la PREMIÈRE clé), la migration ne le recrée pas.
 */
class AddSynchroReferenceIndexesToPurchasesTable extends Migration
{
    private const INDEXES = [
        'purchases_reference_synchro_index' => 'reference_synchro',
        'purchases_setbc_reference_index' => 'setbc_reference',
    ];

    public function up()
    {
        foreach (self::INDEXES as $name => $column) {
            if ($this->hasIndexOn($column, $name)) {
                continue;
            }

            if ($this->isSqlServer()) {
                DB::statement(
                    "CREATE NONCLUSTERED INDEX {$name} ON purchases ({$column})"
                    . ($this->supportsOnlineIndex() ? ' WITH (ONLINE = ON)' : '')
                );

                continue;
            }

            Schema::table('purchases', function (Blueprint $table) use ($name, $column) {
                $table->index($column, $name);
            });
        }
    }

    public function down()
    {
        foreach (array_keys(self::INDEXES) as $name) {
            if (! $this->hasIndex($name)) {
                continue;
            }

            if ($this->isSqlServer()) {
                DB::statement("DROP INDEX {$name} ON purchases");

                continue;
            }

            Schema::table('purchases', function (Blueprint $table) use ($name) {
                $table->dropIndex($name);
            });
        }
    }

    /**
     * Un index qui sert déjà cette recherche existe-t-il ? Sur SQL Server on
     * accepte un index posé à la main sous un autre nom, du moment que la
     * colonne en est la PREMIÈRE clé : un doublon ne ferait que ralentir
     * chaque écriture.
     */
    private function hasIndexOn(string $column, string $name): bool
    {
        if ($this->hasIndex($name)) {
            return true;
        }

        if (! $this->isSqlServer()) {
            return false;
        }

        return ! empty(DB::select(
            "SELECT 1
               FROM sys.index_columns ic
               JOIN sys.columns c ON c.object_id = ic.object_id AND c.column_id = ic.column_id
              WHERE ic.object_id = OBJECT_ID('purchases')
                AND ic.key_ordinal = 1
                AND c.name = ?",
            [$column]
        ));
    }

    /** Laravel 8 n'expose pas de « Schema::hasIndex() ». */
    private function hasIndex(string $name): bool
    {
        $connection = DB::connection();

        if ($this->isSqlServer()) {
            return ! empty($connection->select(
                "SELECT 1 FROM sys.indexes WHERE name = ? AND object_id = OBJECT_ID('purchases')",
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
            ['purchases', $name]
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
