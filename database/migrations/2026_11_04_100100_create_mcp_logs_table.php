<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LE JOURNAL DU SERVEUR MCP — CHAQUE DEMANDE ET CHAQUE RÉPONSE
 * ============================================================================
 *
 * Une ligne par appel : qui (utilisateur, client OAuth, jeton, IP), quoi
 * (méthode JSON-RPC, outil, requête complète), et ce qui a été rendu (réponse
 * complète, statut, durée). Les refus (jeton absent ou expiré, permission
 * manquante, débit dépassé) y figurent aussi.
 *
 * ⚠️ CE JOURNAL CONTIENT DES DONNÉES PERSONNELLES, EN CLAIR, SANS LIMITE DE
 * DURÉE — choix du propriétaire (04/11/2026). En conséquence :
 *   - seuls les porteurs de la permission MCP JOURNAL le lisent ;
 *   - il est en AJOUT SEUL : le modèle refuse update/delete, et le script SQL
 *     de déploiement retire UPDATE/DELETE au compte applicatif sur cette table ;
 *   - les comptes SQL du MCP (lecture, écriture) n'y ont pas accès : Claude ne
 *     peut pas relire le journal, ni l'effacer.
 *
 * Les jetons OAuth, codes et vérificateurs PKCE n'y sont JAMAIS écrits : ils
 * sont masqués avant l'enregistrement (McpLogger).
 */
class CreateMcpLogsTable extends Migration
{
    public function up()
    {
        Schema::create('mcp_logs', function (Blueprint $table) {
            $table->id();
            $table->dateTime('created_at', 3)->index();
            $table->char('user_id', 36)->nullable()->index();
            $table->char('oauth_client_id', 36)->nullable();
            $table->string('token_id', 100)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 300)->nullable();
            // rpc, oauth.register, oauth.authorize, oauth.token, auth.refused,
            // throttled, proposal.confirm, proposal.cancel…
            $table->string('event', 40)->index();
            $table->string('jsonrpc_method', 60)->nullable();
            $table->string('tool', 60)->nullable()->index();
            $table->longText('request')->nullable();
            $table->longText('response')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->boolean('is_error')->default(false);
            $table->unsignedInteger('rows')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('proposal_id', 40)->nullable();
        });
    }

    public function down()
    {
        Schema::dropIfExists('mcp_logs');
    }
}
