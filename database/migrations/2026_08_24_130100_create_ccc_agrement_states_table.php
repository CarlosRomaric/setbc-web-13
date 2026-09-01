<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  CE QU'ON A DÉJÀ VU DES AGRÉMENTS DU CONSEIL
 * ============================================================================
 *
 * Une ligne par demande d'agrément SYDORE (`agrement_op`), recopiée telle qu'on
 * l'a lue au dernier passage.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CETTE TABLE EST INDISPENSABLE, ET PAS UN SIMPLE CONFORT
 * ----------------------------------------------------------------------------
 *
 * On veut réagir à UN ÉVÉNEMENT : « l'agrément de cette coopérative vient de
 * passer à APPROUVÉ ». Or SYDORE ne sait pas raconter ses événements.
 *
 *   - il n'a AUCUNE colonne de dernière modification ;
 *   - `date_agrement` se remplit SUR PLACE, sans laisser de trace ;
 *   - `DATE_demande`, elle, ne bouge plus après le dépôt.
 *
 * La conséquence est décisive : un filigrane sur la date de dépôt, la technique
 * habituelle pour ne lire que le nouveau, raterait SILENCIEUSEMENT toutes les
 * approbations. Il verrait les demandes arriver, jamais les décisions tomber —
 * le Conseil instruit une demande des semaines après son dépôt.
 *
 * La seule méthode correcte est donc de relire l'ensemble à chaque passage et de
 * le COMPARER à ce qu'on avait vu la fois d'avant. Cette table est cette
 * mémoire. À un peu moins de 10 000 lignes au total, la relecture intégrale est
 * bon marché.
 *
 * ----------------------------------------------------------------------------
 *  ELLE SERT AUSSI DE FILE DE TRAVAIL DURABLE
 * ----------------------------------------------------------------------------
 *
 * Une ligne passée à « candidat » y reste tant que la demande n'a pas été
 * créée. Si le processus meurt entre la détection et l'écriture, si le partage
 * de documents est momentanément coupé, ou si un passage est purement et
 * simplement sauté, rien n'est perdu : le passage suivant reprend les candidats
 * en attente. Un événement manqué n'existe pas — il n'est que différé.
 *
 * ⚠️ NE JAMAIS VIDER CETTE TABLE. Elle est la seule chose qui empêche de
 * recréer en masse des demandes pour des coopératives agréées de longue date,
 * et de ressusciter une demande qu'un humain vient de rejeter.
 */
class CreateCccAgrementStatesTable extends Migration
{
    public function up()
    {
        Schema::create('ccc_agrement_states', function (Blueprint $table) {
            /**
             * La clé est celle de SYDORE : « 2026-SC110345-2025 ».
             *
             * Surtout PAS (CODE_OP, CAM_CODE) : ce couple n'est pas unique, une
             * coopérative pouvant redéposer sa demande pour la même campagne.
             * `Agrement_id` est la seule colonne portant une contrainte
             * d'unicité côté Conseil.
             */
            $table->string('agrement_id', 22)->primary();

            $table->string('code_op', 10)->index();
            $table->unsignedInteger('cam_code')->index();
            $table->unsignedInteger('camp_encours')->nullable();

            /**
             * Les deux drapeaux du Conseil, recopiés pour le DIAGNOSTIC SEUL.
             *
             * ⚠️ Ne jamais fonder une décision dessus, en particulier pas sur
             * `validation_agrement` malgré son nom : il vaut 1 dès le dépôt de la
             * demande, et les deux repassent à -1 à la clôture de la campagne.
             * Voir CccAgrementState::estUnAgrementAccorde().
             */
            $table->smallInteger('validation_agrement')->nullable();
            $table->smallInteger('control_agrem')->nullable();

            $table->dateTime('date_demande')->nullable();

            /**
             * LA colonne de référence de toute la détection : c'est elle, et elle
             * seule, qui dit que le Conseil a accordé l'agrément. On compare ce
             * qu'on lit chez lui à ce qui est écrit ici.
             */
            $table->dateTime('date_agrement')->nullable();
            $table->integer('deleg_id')->nullable();
            $table->string('code_depart', 6)->nullable();
            $table->integer('nbre_product')->nullable();

            /**
             * Où en est CETTE ligne chez nous :
             *
             *   amorce     -> vue lors de l'amorçage, ne déclenchera jamais rien
             *   ignore     -> pas approuvée, ou écartée par une règle
             *   candidat   -> approuvée, demande à créer (file de travail)
             *   creee      -> demande créée, ne se redéclenchera plus
             *   rejetee_bo -> un humain a rejeté la demande, on n'y revient pas
             *   echec      -> trop d'échecs successifs, un humain doit regarder
             */
            $table->string('etat', 16)->index();

            /** Pourquoi cette ligne a été ignorée. Sert à COMPTER, voir le rapport. */
            $table->string('motif', 100)->nullable();

            /** Notre horodatage d'approbation — pas celui du Conseil, qui manque souvent. */
            $table->dateTime('approuve_vu_le')->nullable();
            $table->dateTime('traite_le')->nullable();
            $table->uuid('agribusiness_sign_id')->nullable()->index();

            /** L'appel initCoopCreation est-il passé ? Faux = à rejouer depuis Nova. */
            $table->boolean('push_ok')->nullable();

            $table->unsignedTinyInteger('tentatives')->default(0);
            $table->dateTime('derniere_tentative_le')->nullable();
            $table->dateTime('premiere_vue_le')->nullable();
            $table->dateTime('derniere_vue_le')->nullable();

            $table->timestamps();

            /** L'index qui sert à drainer la file à chaque passage. */
            $table->index(['cam_code', 'etat'], 'idx_ccc_agrement_campagne_etat');
        });
    }

    public function down()
    {
        Schema::dropIfExists('ccc_agrement_states');
    }
}
