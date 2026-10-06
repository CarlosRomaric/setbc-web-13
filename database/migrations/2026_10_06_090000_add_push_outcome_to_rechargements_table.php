<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  GARDER LA TRACE DE CE QUI EST RÉELLEMENT PARTI CHEZ PANELYS
 * ============================================================================
 *
 * Jusqu'ici, la table « rechargements » ne gardait AUCUNE trace du sort de
 * l'appel à doCoopProvision. Une demande transmise et une demande jamais partie
 * portaient la même ligne, le même statut « PENDING », et l'écran affichait
 * « Demande envoyée avec succès » dans les deux cas.
 *
 * Conséquence : impossible de savoir laquelle relancer. C'est ce que ces
 * colonnes réparent — elles sont le PRÉALABLE au bouton « Relancer la
 * demande », qui ne peut pas s'afficher « seulement si la demande n'est pas
 * parvenue à PUSH » tant que personne ne sait répondre à cette question.
 *
 * ⚠️ POURQUOI UNE COLONNE POUR LE « feesCode »
 * Ce n'est pas de la donnée métier, c'est la PREUVE. Le constat de production
 * est qu'une demande n'arrive chez Panelys que si le calcul des frais a rendu
 * un code de barème réel. Conserver ce code, c'est pouvoir reconstituer après
 * coup pourquoi une demande précise n'est pas partie — ce qui, aujourd'hui,
 * demande de fouiller les journaux quand ils existent encore.
 */
class AddPushOutcomeToRechargementsTable extends Migration
{
    public function up(): void
    {
        Schema::table('rechargements', function (Blueprint $table) {
            // Le code de barème rendu par calculateFeesByAccount au moment de
            // la soumission. Null quand la passerelle n'en a pas rendu — et
            // c'est exactement le cas où la demande n'arrive pas.
            $table->string('push_fees_code')->nullable();

            // La demande a-t-elle été remise à PUSH ?
            //
            // Défaut à 0 : devant une ligne dont on ne sait rien — toutes
            // celles qui existent déjà — mieux vaut dire « on ignore si elle
            // est partie » que « elle est partie ». Le sens prudent est celui
            // qui fait regarder, pas celui qui rassure.
            $table->boolean('push_transmitted')->default(false);

            // La réponse brute de doCoopProvision, telle quelle.
            //
            // Son contrat exact n'est pas documenté de notre côté : on garde
            // donc le texte complet plutôt que d'en extraire un champ qu'on
            // aurait choisi au jugé. Le jour où Panelys précise la forme d'une
            // réponse réussie, l'historique sera déjà là pour la vérifier.
            $table->text('push_response')->nullable();

            // Combien de fois la demande a été présentée à PUSH, première
            // soumission comprise. Une demande relancée dix fois sans succès
            // est un signal en soi.
            $table->unsignedInteger('push_attempts')->default(0);

            $table->timestamp('push_last_attempt_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rechargements', function (Blueprint $table) {
            $table->dropColumn([
                'push_fees_code',
                'push_transmitted',
                'push_response',
                'push_attempts',
                'push_last_attempt_at',
            ]);
        });
    }
}
