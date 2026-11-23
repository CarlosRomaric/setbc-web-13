<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retire agribusinesses.count_prefarmers.
 *
 * Le compteur décrémenté est remplacé par une LIMITE de configuration
 * (config/cooperatives.php, clé prefarmer_limit) comparée au nombre réel de
 * pré-enregistrés de la coopérative. Un nombre recompté ne peut pas dériver,
 * alors qu'un compteur se décale dès qu'un producteur change de kyc ou est
 * supprimé sans passer par la synchro.
 *
 * Nouvelle migration plutôt que suppression de 2026_11_11_100000 : celle-ci est
 * déjà sur test/phase-1-caracterisation et a pu être jouée sur des bases de
 * développeurs. hasColumn() rend la migration sans effet là où elle ne l'a pas été.
 *
 * Sous SQL Server, la contrainte DEFAULT (10) doit être supprimée avant
 * DROP COLUMN. Laravel la cherche dans OBJECT_ID('[dbo].[agribusinesses]'),
 * or sur QA et prod la table est dans le schéma setbc_ci : la contrainte n'est
 * pas trouvée et DROP COLUMN échoue (« The object 'DF__agribusin__count__…' is
 * dependent on column »). On la supprime donc nous-mêmes, en résolvant la table
 * sans schéma, comme le fait l'ALTER TABLE généré par Laravel.
 */
class DropCountPrefarmersFromAgribusinessesTable extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('agribusinesses', 'count_prefarmers')) {
            if (DB::getDriverName() === 'sqlsrv') {
                $this->dropDefaultConstraint('agribusinesses', 'count_prefarmers');
            }

            Schema::table('agribusinesses', function (Blueprint $table) {
                $table->dropColumn('count_prefarmers');
            });
        }
    }

    public function down()
    {
        if (!Schema::hasColumn('agribusinesses', 'count_prefarmers')) {
            Schema::table('agribusinesses', function (Blueprint $table) {
                $table->integer('count_prefarmers')->default(10);
            });
        }
    }

    /**
     * Supprime la contrainte DEFAULT d'une colonne, quel que soit le schéma de
     * la table (schéma par défaut de l'utilisateur de connexion).
     */
    private function dropDefaultConstraint(string $table, string $column): void
    {
        $table = DB::getTablePrefix() . $table;

        $constraint = DB::selectOne(
            "SELECT dc.name AS name, s.name AS schema_name
               FROM sys.default_constraints dc
               JOIN sys.columns c ON c.object_id = dc.parent_object_id AND c.column_id = dc.parent_column_id
               JOIN sys.tables t ON t.object_id = dc.parent_object_id
               JOIN sys.schemas s ON s.schema_id = t.schema_id
              WHERE dc.parent_object_id = OBJECT_ID(?) AND c.name = ?",
            [$table, $column]
        );

        if ($constraint) {
            DB::statement(sprintf(
                'ALTER TABLE [%s].[%s] DROP CONSTRAINT [%s]',
                $constraint->schema_name,
                $table,
                $constraint->name
            ));
        }
    }
}
