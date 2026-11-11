<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
 * Sous SQL Server, Laravel supprime d'abord la contrainte DEFAULT (10) de la
 * colonne, sans quoi DROP COLUMN échoue.
 */
class DropCountPrefarmersFromAgribusinessesTable extends Migration
{
    public function up()
    {
        if (Schema::hasColumn('agribusinesses', 'count_prefarmers')) {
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
}
