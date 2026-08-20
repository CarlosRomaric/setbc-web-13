<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LES GUIDES UTILISATEUR (PDF)
 * ============================================================================
 *
 * Une ligne = un document mis à disposition des utilisateurs : manuel de prise
 * en main, mode opératoire, note de version.
 *
 * ⚠️ LE FICHIER N'EST PAS DANS LA BASE. On n'y range que le CHEMIN vers le PDF ;
 * l'octet, lui, vit sur un disque de stockage. Mettre des mégaoctets de binaire
 * dans une colonne alourdirait chaque sauvegarde de base et chaque réplication,
 * pour un gain nul.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI ON STOCKE AUSSI LE NOM DU DISQUE (colonne « disk »)
 * ----------------------------------------------------------------------------
 *
 * Le disque de destination est un réglage (config/setbc.php -> user_manuals.disk),
 * pour pouvoir passer de « local » à « s3 » sans redéployer. Mais si l'on ne
 * gardait pas, ligne par ligne, le disque sur lequel CE fichier a été déposé, le
 * jour où l'on bascule vers s3 tous les documents déjà déposés deviendraient
 * introuvables — l'application les chercherait au mauvais endroit, silencieusement.
 * Chaque ligne se souvient donc d'où elle vient.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI DEUX NOMS DE FICHIER
 * ----------------------------------------------------------------------------
 *
 *   file_path     -> le nom sur le disque, tiré au hasard par le framework
 *                    (« user-manuals/9xKq2....pdf »)
 *   original_name -> le nom que l'utilisateur voyait sur son poste
 *                    (« Manuel délégué v3.pdf »)
 *
 * On ne réutilise JAMAIS le nom d'origine comme nom de fichier : deux dépôts
 * homonymes s'écraseraient l'un l'autre, et un nom fabriqué (« ../../.env »)
 * pourrait faire écrire ailleurs que prévu. Mais on le conserve, parce que c'est
 * lui qu'on rend à l'utilisateur au téléchargement — recevoir « 9xKq2....pdf »
 * dans son dossier « Téléchargements » n'aide personne.
 */
class CreateUserManualsTable extends Migration
{
    public function up()
    {
        Schema::create('user_manuals', function (Blueprint $table) {
            $table->uuid('id')->primary();

            /** Le titre affiché dans la liste. Saisi par le gestionnaire. */
            $table->string('title', 190);

            /** À quoi sert ce document, en une phrase. Facultatif. */
            $table->text('description')->nullable();

            /** Le disque sur lequel CE fichier a été déposé (voir l'en-tête). */
            $table->string('disk', 30);

            /** Le chemin sur ce disque : « user-manuals/<nom tiré au hasard>.pdf ». */
            $table->string('file_path', 255);

            /** Le nom d'origine, rendu à l'utilisateur au téléchargement. */
            $table->string('original_name', 255);

            /** Taille en octets, affichée dans la liste (« 1,4 Mo »). */
            $table->unsignedBigInteger('file_size')->default(0);

            /** Le gestionnaire qui a déposé le document. Nullable : les seeders n'en ont pas. */
            $table->uuid('uploaded_by')->nullable();

            $table->timestamps();

            /** La seule requête réelle : la liste, du plus récent au plus ancien. */
            $table->index('created_at', 'user_manuals_recent');
        });
    }

    public function down()
    {
        // ⚠️ Cette migration ne supprime QUE les lignes. Les PDF déposés restent
        // sur le disque : les effacer ici rendrait un « migrate:fresh » de
        // développement destructeur pour des fichiers de production partagés.
        Schema::dropIfExists('user_manuals');
    }
}
