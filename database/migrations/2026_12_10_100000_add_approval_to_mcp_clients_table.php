<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pentest Panelys 09/12/2026, V5 : l'enregistrement d'un client MCP est ouvert à
 * tous (RFC 7591). Un client fraîchement enregistré reste désormais EN ATTENTE :
 * pas d'écran de consentement, pas de jeton, pas d'accès à /mcp tant qu'un
 * porteur de MCP JOURNAL ne l'a pas approuvé (écran « Connexions MCP »).
 *
 * Ne sont approuvés d'office que les clients DÉJÀ UTILISÉS (un utilisateur s'y
 * est connecté au moins une fois), pour ne couper personne. Les autres — un
 * client enregistré par un tiers quand l'enregistrement était ouvert — restent
 * en attente, à trier sur l'écran (revue appsec du lot 2).
 * ⚠️ Le client « Pentest Panelys » du rapport A été utilisé : le retirer avant
 * ou juste après la migration.
 */
class AddApprovalToMcpClientsTable extends Migration
{
    public function up()
    {
        Schema::table('mcp_clients', function (Blueprint $table) {
            $table->dateTime('approved_at')->nullable();
            // char(36) comme users.id (voir create_mcp_clients_table).
            $table->char('approved_by', 36)->nullable();
        });

        DB::table('mcp_clients')
            ->whereNull('approved_at')
            ->whereNotNull('last_authorized_at')
            ->update(['approved_at' => now()]);
    }

    public function down()
    {
        Schema::table('mcp_clients', function (Blueprint $table) {
            $table->dropColumn(['approved_at', 'approved_by']);
        });
    }
}
