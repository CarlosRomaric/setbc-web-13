<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nombre de producteurs que la coopérative peut ENCORE pré-enregistrer depuis
 * le mobile (POST /api/v1/farmers-synchronisation).
 *
 * Demande du 11/11/2026 : 10 pré-enregistrements par coopérative, tous délégués
 * confondus. Chaque producteur pré-enregistré créé retire 1 au compteur ; à 0,
 * la synchro refuse les nouveaux producteurs de cette coopérative.
 *
 * NOT NULL avec défaut 10 : à l'ajout de la colonne, MySQL (local) comme
 * SQL Server (QA/PROD) écrivent 10 sur TOUTES les coopératives existantes.
 * Les pré-enregistrés d'avant la mise en place ne sont donc pas décomptés.
 *
 * Pour redonner des places à une coopérative : modifier cette colonne.
 */
class AddCountPrefarmersToAgribusinessesTable extends Migration
{
    public function up()
    {
        Schema::table('agribusinesses', function (Blueprint $table) {
            $table->integer('count_prefarmers')->default(10);
        });
    }

    public function down()
    {
        // Sur SQL Server, dropColumn supprime d'abord la contrainte DEFAULT
        // (SqlServerGrammar::compileDropColumn), sans quoi la colonne resterait.
        Schema::table('agribusinesses', function (Blueprint $table) {
            $table->dropColumn('count_prefarmers');
        });
    }
}
