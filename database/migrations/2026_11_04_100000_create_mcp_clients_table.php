<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 *  LES CLIENTS OAUTH ENREGISTRÉS PAR CLAUDE (serveur MCP)
 * ============================================================================
 *
 * Claude s'enregistre lui-même comme client OAuth (POST /oauth/register,
 * RFC 7591) avant de demander à l'utilisateur de se connecter. Le client est
 * créé dans oauth_clients, comme tout client Passport ; CETTE table-ci dit
 * lesquels sont des clients MCP.
 *
 * C'est elle que /mcp consulte : un jeton n'ouvre /mcp que s'il a été émis pour
 * un client de cette liste. Sans elle, n'importe quel jeton de l'application
 * mobile (scope « * ») passerait — Passport considère que « * » couvre tout.
 *
 * On n'ajoute pas de colonne à oauth_clients : la table appartient à Passport,
 * et une montée de version pourrait la reconstruire.
 */
class CreateMcpClientsTable extends Migration
{
    public function up()
    {
        Schema::create('mcp_clients', function (Blueprint $table) {
            $table->id();
            // char(36), comme export_files.user_id : uuid() donnerait sur SQL
            // Server un uniqueidentifier rendu en MAJUSCULES, et la comparaison
            // avec oauth_clients.id échouerait.
            $table->char('oauth_client_id', 36)->unique();
            $table->string('client_name', 200)->nullable();
            $table->string('registered_ip', 45)->nullable();
            $table->string('registered_user_agent', 300)->nullable();
            // Dernier échange réussi d'un code d'autorisation = dernière fois
            // qu'un utilisateur s'est connecté et a consenti. Au-delà de
            // mcp.refresh_token_days, le renouvellement est refusé et il faut se
            // reconnecter (GuardMcpOAuth). Les jetons de renouvellement de
            // Passport tournent à chaque usage : leur date ne dit rien de ça.
            $table->dateTime('last_authorized_at')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('mcp_clients');
    }
}
