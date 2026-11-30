<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retire agribusinesses.interop_ouvert.
 *
 * L'ouverture de l'interopérabilité (achat Mobile Money) par coopérative ne
 * vit plus en base : elle se règle dans config/interoperabilite.php, comme le
 * chargement sans scan (config/chargement.php). Décision du tech lead.
 *
 * Nouvelle migration plutôt que suppression de 2026_11_30_100000 : celle-ci est
 * déjà sur test/phase-1-caracterisation (poussée) et a pu être jouée sur des
 * bases. hasColumn() rend cette migration sans effet là où la colonne n'existe
 * pas.
 *
 * Sous SQL Server, la contrainte DEFAULT (1) doit être supprimée avant
 * DROP COLUMN, en résolvant la table sans schéma (setbc_ci en QA et prod, pas
 * dbo) — même procédé que 2026_11_12_100000_drop_count_prefarmers.
 */
class DropInteropOuvertFromAgribusinessesTable extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('agribusinesses', 'interop_ouvert')) {
            if (DB::getDriverName() === 'sqlsrv') {
                $this->dropDefaultConstraint('agribusinesses', 'interop_ouvert');
            }

            Schema::table('agribusinesses', function (Blueprint $table) {
                $table->dropColumn('interop_ouvert');
            });
        }
    }

    public function down()
    {
        if (!Schema::hasColumn('agribusinesses', 'interop_ouvert')) {
            Schema::table('agribusinesses', function (Blueprint $table) {
                $table->boolean('interop_ouvert')->default(true);
            });
        }
    }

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
