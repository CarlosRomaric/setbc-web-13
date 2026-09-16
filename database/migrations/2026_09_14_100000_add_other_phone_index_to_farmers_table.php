<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  L'INDEX QUI MANQUAIT À LA SYNCHRONISATION DES PRODUCTEURS
 * ============================================================================
 *
 * Incident des 11, 12 et 13 septembre 2026 : le site est tombé trois jours de
 * suite vers 17 h 30, à l'heure où les agents synchronisent les producteurs
 * enregistrés dans la journée.
 *
 * ----------------------------------------------------------------------------
 *  LA REQUÊTE EN CAUSE
 * ----------------------------------------------------------------------------
 *
 * FarmerController::getAllExistingPhoneNumbers(), appelée à CHAQUE
 * « POST /api/v1/farmers-synchronisation » :
 *
 *     SELECT phone, other_phone FROM farmers
 *      WHERE phone IN (…) OR other_phone IN (…)
 *
 * « phone » est indexé, « other_phone » ne l'était pas. À cause du OR, SQL
 * Server ne peut pas se contenter de l'index de « phone » : il LIT LA TABLE
 * ENTIÈRE (plus d'un million de producteurs) à chaque synchronisation.
 *
 * Et cette lecture attend les verrous des autres synchronisations en cours,
 * chacune tenant les siens jusqu'à la fin de sa transaction. Aux heures de
 * pointe elles s'attendent en chaîne, les terminaux renvoient celles qui
 * expirent, les 100 processus PHP finissent tous bloqués — puis Apache, puis
 * le site entier.
 *
 * Avec un index sur chacune des deux colonnes, SQL Server cherche chaque côté
 * du OR séparément et ne lit plus que les lignes concernées.
 *
 * ----------------------------------------------------------------------------
 *  « INCLUDE (phone) »
 * ----------------------------------------------------------------------------
 *
 * La requête lit les deux colonnes. En rangeant « phone » dans l'index, SQL
 * Server a tout sous la main et ne retourne pas dans la table pour chaque
 * ligne trouvée. Laravel 8 ne sait pas écrire INCLUDE : d'où le SQL brut.
 * MySQL (local) ne connaît pas INCLUDE : un index simple y suffit.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ À LIRE AVANT DE PASSER CETTE MIGRATION EN PRODUCTION
 * ----------------------------------------------------------------------------
 *
 * Hors édition Enterprise, SQL Server construit l'index HORS LIGNE : pendant
 * la construction, les lectures de « farmers » passent mais les ÉCRITURES
 * attendent — enregistrements et synchronisations de producteurs compris.
 * Compter de quelques secondes à quelques minutes sur cette volumétrie.
 *
 * À passer le soir ou la nuit, JAMAIS vers 17 h. Sur une édition qui le
 * permet, la migration construit l'index EN LIGNE, sans bloquer personne.
 *
 * Si l'index a déjà été posé à la main pendant l'incident (même nom, ou tout
 * index dont « other_phone » est la première colonne), la migration ne fait
 * rien.
 */
class AddOtherPhoneIndexToFarmersTable extends Migration
{
    private const INDEX = 'farmers_other_phone_index';

    public function up()
    {
        if ($this->hasOtherPhoneIndex()) {
            return;
        }

        if ($this->isSqlServer()) {
            DB::statement(
                'CREATE NONCLUSTERED INDEX ' . self::INDEX . ' ON farmers (other_phone) INCLUDE (phone)'
                . ($this->supportsOnlineIndex() ? ' WITH (ONLINE = ON)' : '')
            );

            return;
        }

        Schema::table('farmers', function (Blueprint $table) {
            $table->index('other_phone', self::INDEX);
        });
    }

    public function down()
    {
        if (! $this->hasIndex(self::INDEX)) {
            return;
        }

        if ($this->isSqlServer()) {
            DB::statement('DROP INDEX ' . self::INDEX . ' ON farmers');

            return;
        }

        Schema::table('farmers', function (Blueprint $table) {
            $table->dropIndex(self::INDEX);
        });
    }

    /**
     * Un index qui sert déjà cette recherche existe-t-il ?
     *
     * Sur SQL Server, on accepte aussi un index posé à la main sous un autre
     * nom : ce qui compte, c'est que « other_phone » en soit la PREMIÈRE
     * colonne. En créer un second ne ferait que ralentir chaque écriture.
     */
    private function hasOtherPhoneIndex(): bool
    {
        if ($this->hasIndex(self::INDEX)) {
            return true;
        }

        if (! $this->isSqlServer()) {
            return false;
        }

        return ! empty(DB::select(
            "SELECT 1
               FROM sys.index_columns ic
               JOIN sys.columns c ON c.object_id = ic.object_id AND c.column_id = ic.column_id
              WHERE ic.object_id = OBJECT_ID('farmers')
                AND ic.key_ordinal = 1
                AND c.name = 'other_phone'"
        ));
    }

    /**
     * Même vérification que 2026_08_05_100000_add_list_indexes_to_farmers_table :
     * Laravel 8 n'expose pas de « Schema::hasIndex() ».
     */
    private function hasIndex(string $name): bool
    {
        $connection = DB::connection();

        if ($this->isSqlServer()) {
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

    /**
     * La construction en ligne n'existe qu'en Enterprise (Developer et
     * Evaluation comptent comme tels : EngineEdition = 3), sur Azure SQL
     * Database (5) et sur Managed Instance (8). En Standard, « ONLINE = ON »
     * ferait échouer la migration.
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
