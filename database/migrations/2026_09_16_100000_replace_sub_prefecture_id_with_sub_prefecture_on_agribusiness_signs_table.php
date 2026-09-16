<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LA SOUS-PRÉFECTURE DU SIÈGE DEVIENT UN LIBELLÉ, ET CESSE D'ÊTRE PERDUE
 * ============================================================================
 *
 * Le formulaire d'inscription demande « Sous-préfecture du siège » sous forme
 * de TEXTE LIBRE, depuis toujours. La table, elle, attendait un
 * `sub_prefecture_id` : un entier pointant vers la table `sub_prefectures`.
 *
 * Deux formes incompatibles, donc personne ne branchait l'une sur l'autre : la
 * saisie transitait par le brouillon de l'étape 1 puis disparaissait purement
 * et simplement. Le champ était rempli par l'utilisateur, et n'arrivait nulle
 * part.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CE N'EST PAS UN SIMPLE « RENAME »
 * ----------------------------------------------------------------------------
 *
 * On ne renomme pas `sub_prefecture_id` en `sub_prefecture` : on le REMPLACE.
 * Ce qui change n'est pas seulement le nom, c'est la nature de la colonne —
 * un entier porteur d'une clé étrangère devient une chaîne de caractères.
 * Il faut donc, dans cet ordre : créer la nouvelle colonne, y reporter ce que
 * l'ancienne contenait, puis défaire la clé étrangère et l'index avant de
 * pouvoir supprimer l'ancienne. Une base refuse de supprimer une colonne
 * encore tenue par une contrainte.
 *
 * ----------------------------------------------------------------------------
 *  LA REPRISE DES DONNÉES : PETITE, MAIS PAS FACULTATIVE
 * ----------------------------------------------------------------------------
 *
 * En local, `sub_prefectures` est vide et aucune demande ne référence quoi que
 * ce soit : la reprise ne fait rien. Ce n'est PAS une preuve pour la
 * production, qui tourne sur SQL Server avec de vraies données. On reporte
 * donc le nom de la sous-préfecture avant de supprimer la colonne — supprimer
 * d'abord et regarder ensuite, c'est perdre définitivement.
 *
 * La boucle remplace une jointure dans un UPDATE : la syntaxe d'un
 * « UPDATE ... JOIN » n'est pas la même sous MySQL et sous SQL Server, alors
 * qu'une suite de petits UPDATE ciblés fonctionne à l'identique partout.
 * `sub_prefectures` compte quelques centaines de lignes au plus : le coût est
 * négligeable, et c'est payé une seule fois.
 */
class ReplaceSubPrefectureIdWithSubPrefectureOnAgribusinessSignsTable extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('agribusiness_signs', 'sub_prefecture')) {
            Schema::table('agribusiness_signs', function (Blueprint $table) {
                $table->string('sub_prefecture')->nullable()->after('certification_id');
            });
        }

        if (! Schema::hasColumn('agribusiness_signs', 'sub_prefecture_id')) {
            return;
        }

        // Reprise : l'identifiant devient le libellé qu'il désignait.
        DB::table('sub_prefectures')->orderBy('id')->chunk(200, function ($sousPrefectures) {
            foreach ($sousPrefectures as $sousPrefecture) {
                DB::table('agribusiness_signs')
                    ->where('sub_prefecture_id', $sousPrefecture->id)
                    ->update(['sub_prefecture' => $sousPrefecture->name]);
            }
        });

        Schema::table('agribusiness_signs', function (Blueprint $table) {
            // La clé étrangère d'abord, l'index ensuite : tant que l'une ou
            // l'autre tient la colonne, la base refuse de la supprimer.
            $table->dropForeign('agribusiness_signs_sub_prefecture_id_foreign');
            $table->dropIndex('agribusiness_signs_sub_prefecture_id_index');
            $table->dropColumn('sub_prefecture_id');
        });
    }

    /**
     * Remet la colonne d'origine, sa clé étrangère et son index.
     *
     * ⚠️ Le retour en arrière ne peut PAS retrouver les identifiants : un nom
     * de sous-préfecture ne désigne pas forcément une ligne unique de
     * `sub_prefectures`, et les demandes saisies après cette migration
     * contiennent du texte libre qui ne correspond à aucune ligne. On restitue
     * donc la structure, pas le contenu — et le texte libre reste disponible
     * dans `sub_prefecture` tant qu'on ne supprime pas cette colonne.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('agribusiness_signs', 'sub_prefecture_id')) {
            Schema::table('agribusiness_signs', function (Blueprint $table) {
                $table->bigInteger('sub_prefecture_id')->index()->unsigned()->nullable();

                $table->foreign('sub_prefecture_id')
                    ->references('id')
                    ->on('sub_prefectures')
                    ->onDelete('cascade');
            });
        }

        if (Schema::hasColumn('agribusiness_signs', 'sub_prefecture')) {
            Schema::table('agribusiness_signs', function (Blueprint $table) {
                $table->dropColumn('sub_prefecture');
            });
        }
    }
}
