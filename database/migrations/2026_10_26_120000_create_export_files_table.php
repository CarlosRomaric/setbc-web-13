<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LES FICHIERS D'EXPORT QUE LE MAIL N'A PAS PU LIVRER
 * ============================================================================
 *
 * Une ligne = un classeur prêt, gardé sur le serveur parce que son envoi par
 * mail a échoué définitivement (toutes les tentatives épuisées).
 *
 * ⚠️ POURQUOI UNE TABLE, ET PAS SEULEMENT UN MAIL AVEC UN LIEN.
 *
 * Le 23/10, le serveur de mail a refusé toutes les connexions pendant tout un
 * après-midi. Le mail qui annonce l'échec passe par CE MÊME serveur : il peut
 * se perdre lui aussi. Cette table est le canal qui ne dépend pas du mail —
 * l'application la lit pour afficher, à la prochaine connexion du demandeur,
 * « votre fichier est prêt, téléchargez-le ».
 *
 * Elle sert aussi de garde : le lien de téléchargement ne donne accès qu'à une
 * ligne de cette table, jamais à un chemin de fichier choisi par le navigateur,
 * et seulement à son propriétaire (user_id).
 *
 * Pas de clé étrangère, comme sealed_removals : la suppression d'un compte ne
 * doit pas échouer à cause d'un fichier en attente. Le nettoyage quotidien
 * (export-files:purge) efface les lignes et les fichiers expirés.
 */
class CreateExportFilesTable extends Migration
{
    public function up()
    {
        Schema::create('export_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // ⚠️ char(36), et PAS uuid(). Sur SQL Server, uuid() crée une
            // colonne « uniqueidentifier », que SQL Server renvoie en
            // MAJUSCULES — alors que users.id est un nchar(36) en minuscules.
            // Le propriétaire d'un fichier ne se reconnaissait plus lui-même
            // (404 sur son propre export), en QA et en PROD seulement : MySQL,
            // en local, rend la casse d'origine. Même type que users.id.
            $table->char('user_id', 36)->index();
            $table->string('filename', 255);          // le nom présenté à l'utilisateur
            $table->string('path', 500);              // relatif au disque « local »
            $table->dateTime('expires_at')->index();
            $table->dateTime('downloaded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('export_files');
    }
}
