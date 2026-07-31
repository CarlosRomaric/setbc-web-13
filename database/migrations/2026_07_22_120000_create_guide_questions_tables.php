<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LES TABLES DU GUIDE INTERACTIF
 * ============================================================================
 *
 * Le guide interactif est une FAQ intégrée : un utilisateur coopérative ouvre
 * un petit volet, voit une liste de questions préparées, en choisit une, et lit
 * (ou écoute) la réponse. Le contenu est saisi par un DEVELOPER — l'aide grandit
 * donc sans qu'on touche au code.
 *
 * Deux tables, parce qu'une même question peut viser PLUSIEURS publics :
 *
 *   guide_questions           = une question + sa réponse (le contenu)
 *   guide_question_audiences  = à quels publics cette question s'adresse
 *
 * On sépare les publics dans une table de liaison plutôt que de les entasser
 * dans une colonne « COOPERATIVE,ADG » : chercher « toutes les questions pour
 * ADG » devient une simple jointure indexée, portable, et sans risque de faux
 * positif (« ADG » qui matcherait « ADGX »). Ajouter un public plus tard = une
 * ligne de plus, jamais une migration.
 *
 * ----------------------------------------------------------------------------
 *  COMPATIBILITÉ MySQL (local) / SQL SERVER (qualité + production)
 * ----------------------------------------------------------------------------
 *
 *   • uuid() pour la clé de guide_questions : cohérent avec le reste de l'app
 *     (App\Models\Model génère un UUID à la création). Sur SQL Server, uuid
 *     devient uniqueidentifier.
 *   • boolean() donne tinyint(1) sur MySQL, bit sur SQL Server — Laravel s'en
 *     charge, on ne compare jamais à TRUE/1 en SQL brut.
 *   • Chaîne indexée COURTE pour « audience » (30) : les index MySQL/InnoDB sont
 *     plafonnés, et en utf8mb4 chaque caractère pèse 4 octets.
 *   • Aucune fonction SQL propre à un moteur : tout passe par le query builder.
 */
class CreateGuideQuestionsTables extends Migration
{
    public function up()
    {
        // ---- Le contenu : une question, une réponse -------------------------
        Schema::create('guide_questions', function (Blueprint $table) {
            $table->uuid('id')->primary();

            /**
             * La question telle qu'affichée dans la liste. 500 caractères
             * suffisent largement pour une question de FAQ, et la colonne n'est
             * pas indexée : sa longueur ne pose donc aucun souci de portabilité.
             */
            $table->string('question', 500);

            /** La réponse, potentiellement longue (plusieurs paragraphes). */
            $table->text('answer');

            /**
             * L'ordre d'affichage dans la liste. Plus le nombre est petit, plus
             * la question remonte. Deux questions peuvent partager la même
             * position (l'ordre entre elles est alors indifférent).
             */
            $table->unsignedInteger('position')->default(0);

            /**
             * Un interrupteur, pas une suppression : on peut retirer une question
             * de l'affichage sans perdre son contenu (utile pour préparer une
             * réponse avant de la publier, ou retirer une info devenue fausse).
             */
            $table->boolean('is_active')->default(true);

            /** Le DEVELOPER qui a créé la question — traçabilité. */
            $table->uuid('created_by')->nullable();

            $table->timestamps();

            /** L'affichage lit toujours « les questions actives, dans l'ordre ». */
            $table->index('is_active');
            $table->index('position');
        });

        // ---- Le ciblage : à quels publics chaque question s'adresse ---------
        Schema::create('guide_question_audiences', function (Blueprint $table) {
            // Clé technique auto-incrémentée : cette table de liaison n'est
            // jamais référencée ailleurs, un bigint suffit et reste portable.
            $table->id();

            $table->uuid('guide_question_id');

            /**
             * La clé du public : « COOPERATIVE », « ADG »… Les valeurs possibles
             * vivent dans config/guide.php, pas en dur ici — le schéma n'a pas à
             * connaître la liste, seulement à la stocker.
             */
            $table->string('audience', 30);

            /**
             * Un même couple (question, public) ne doit exister qu'une fois :
             * cocher deux fois « ADG » pour la même question n'a pas de sens, et
             * la base le refuse plutôt que de nous laisser des doublons.
             */
            $table->unique(['guide_question_id', 'audience']);

            /** Recherche réelle : « toutes les questions pour ce public ». */
            $table->index('audience');

            /**
             * Si la question disparaît, ses lignes de ciblage disparaissent avec
             * elle : pas de ciblage orphelin qui pointe dans le vide.
             */
            $table->foreign('guide_question_id', 'guide_audiences_question_fk')
                ->references('id')
                ->on('guide_questions')
                ->onDelete('cascade');
        });
    }

    public function down()
    {
        // Ordre inverse de la création : la table de liaison porte la clé
        // étrangère, on la retire donc avant la table qu'elle référence.
        Schema::dropIfExists('guide_question_audiences');
        Schema::dropIfExists('guide_questions');
    }
}
