<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La coopérative a-t-elle accès à l'achat interopérabilité (Mobile Money) ?
 *
 * ⚠️ DÉFAUT À 1 : TOUTES LES COOPÉRATIVES RESTENT OUVERTES AU DÉPLOIEMENT.
 * Le parcours était ouvert à tout le monde avant cette colonne. Un défaut à 0
 * couperait le Mobile Money à toutes les coopératives en production, le jour
 * même de la livraison. On ferme ensuite coopérative par coopérative, depuis
 * Nova (voir App\Support\InteroperabiliteAccess).
 *
 * NOT NULL + défaut : MySQL comme SQL Server remplissent les lignes existantes,
 * sans reprise de données.
 *
 * Retour arrière sous SQL Server : la contrainte DEFAULT doit être supprimée
 * avant DROP COLUMN, en résolvant la table sans schéma (setbc_ci en QA et prod,
 * pas dbo) — même procédé que 2026_11_12_100000_drop_count_prefarmers.
 */
class AddInteropOuvertToAgribusinessesTable extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('agribusinesses', 'interop_ouvert')) {
            Schema::table('agribusinesses', function (Blueprint $table) {
                $table->boolean('interop_ouvert')->default(true);
            });
        }
    }

    public function down()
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
