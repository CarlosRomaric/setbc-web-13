<?php

namespace App\Console\Commands;

use App\Models\McpClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  RÉVOQUER LES VIEUX JETONS DU SERVEUR MCP
 * ============================================================================
 *
 * Passport règle la durée des jetons pour TOUTE l'application, et l'application
 * mobile vit avec des jetons d'un an. Pour les clients MCP, on veut bien plus
 * court ; /mcp refuse déjà un jeton d'accès de plus d'une heure (McpAuthenticate),
 * mais le jeton de RENOUVELLEMENT permettrait d'en obtenir un neuf indéfiniment.
 *
 * GuardMcpOAuth refuse déjà ce renouvellement au-delà de mcp.refresh_token_days
 * après la dernière connexion. Cette commande fait le ménage en base, pour les
 * seuls clients MCP :
 *   - les jetons d'accès de plus de mcp.access_token_minutes sont révoqués ;
 *   - les jetons de renouvellement des clients dont la dernière connexion date
 *     de plus de mcp.refresh_token_days sont révoqués.
 *
 * Planifiée toutes les heures (Console\Kernel). Rien n'est effacé : on révoque.
 */
class ExpireMcpTokens extends Command
{
    protected $signature = 'mcp:expire-tokens';

    protected $description = 'Révoque les jetons OAuth des clients MCP au-delà de leur durée de vie';

    public function handle()
    {
        $clients = McpClient::pluck('oauth_client_id')->map(function ($id) {
            return (string) $id;
        })->all();

        if ($clients === []) {
            $this->info('Aucun client MCP.');

            return 0;
        }

        $access = DB::table('oauth_access_tokens')
            ->whereIn('client_id', $clients)
            ->where('revoked', false)
            ->where('created_at', '<', now()->subMinutes(config('mcp.access_token_minutes')))
            ->update(['revoked' => true, 'updated_at' => now()]);

        $refresh = DB::table('oauth_refresh_tokens')
            ->where('revoked', false)
            ->whereIn('access_token_id', function ($query) {
                $query->select('id')
                    ->from('oauth_access_tokens')
                    ->whereIn('client_id', McpClient::query()
                        ->select('oauth_client_id')
                        ->where(function ($q) {
                            $q->whereNull('last_authorized_at')
                                ->orWhere('last_authorized_at', '<', now()->subDays(config('mcp.refresh_token_days')));
                        }));
            })
            ->update(['revoked' => true]);

        $this->info("Jetons MCP révoqués : {$access} d'accès, {$refresh} de renouvellement.");

        return 0;
    }
}
