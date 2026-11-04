<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LES CORRECTIONS PROPOSÉES PAR CLAUDE, EN ATTENTE DE CONFIRMATION
 * ============================================================================
 *
 * Claude ne modifie rien lui-même. Il PROPOSE (outil propose_redis_change, et à
 * l'étape 3 propose_write pour le SQL) ; la proposition est enregistrée ici avec
 * l'état constaté au moment de la proposition (« rehearsal »). L'utilisateur qui
 * l'a demandée la relit dans le back-office et la CONFIRME — ou l'annule — dans
 * les 10 minutes.
 *
 * À la confirmation, l'état est relu : s'il a changé depuis la proposition
 * (un autre sac scanné, une clé déjà supprimée…), rien n'est exécuté.
 *
 * Le statut change (pending → confirmed / cancelled / failed / mismatch), donc
 * cette table n'est pas en ajout seul ; c'est mcp_logs qui garde la trace
 * intangible de chaque proposition et de chaque confirmation.
 */
class CreateMcpProposalsTable extends Migration
{
    public function up()
    {
        Schema::create('mcp_proposals', function (Blueprint $table) {
            $table->string('id', 40)->primary();
            $table->char('user_id', 36)->index();
            $table->string('kind', 20);                 // redis (sql à l'étape 3)
            $table->string('summary', 300);
            $table->longText('side_effects')->nullable(); // JSON
            $table->longText('operations');               // JSON, tel que validé
            $table->longText('rehearsal');                // JSON, état constaté à la proposition
            $table->string('status', 20)->default('pending')->index();
            $table->dateTime('expires_at');
            $table->dateTime('decided_at')->nullable();
            $table->longText('result')->nullable();       // JSON, ce que la confirmation a fait
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('mcp_proposals');
    }
}
