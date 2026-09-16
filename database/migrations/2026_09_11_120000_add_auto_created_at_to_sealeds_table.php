<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Date à laquelle un scellé a été créé à l'usage, faute d'exister au moment du
 * scan (voir App\Services\Sealed\SealedUsage). NULL pour tous les scellés
 * créés par un lot.
 *
 * ⚠️ Colonne NULLABLE et SANS valeur par défaut, volontairement : sur SQL Server
 * c'est une simple modification de métadonnées, instantanée, alors qu'une
 * colonne NOT NULL avec défaut réécrirait les ~9 millions de lignes de la table
 * en la verrouillant, en pleine campagne.
 *
 * Pas d'index non plus : les requêtes passent par lot_id (indexé), les scellés
 * créés à l'usage n'ayant pas de lot tant qu'aucun lot ne les a rattachés.
 */
class AddAutoCreatedAtToSealedsTable extends Migration
{
    public function up()
    {
        Schema::table('sealeds', function (Blueprint $table) {
            $table->timestamp('auto_created_at')->nullable();
        });
    }

    public function down()
    {
        Schema::table('sealeds', function (Blueprint $table) {
            $table->dropColumn('auto_created_at');
        });
    }
}
