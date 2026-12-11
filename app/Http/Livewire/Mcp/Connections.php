<?php

namespace App\Http\Livewire\Mcp;

use App\Models\McpClient;
use App\Services\Mcp\McpLogger;
use App\Support\McpAccess;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * ============================================================================
 *  LES CONNEXIONS CLAUDE OUVERTES, ET LEUR RETRAIT
 * ============================================================================
 *
 * Une ligne = un client MCP (une installation de Claude) × un utilisateur, avec
 * des jetons encore valides. « Retirer » révoque d'un coup ses jetons d'accès ET
 * de renouvellement : Claude perd l'accès au prochain appel, et l'utilisateur
 * doit se reconnecter pour le retrouver.
 *
 * ⚠️ SÉCURITÉ : on revérifie le droit à chaque action, et un utilisateur ne peut
 * retirer QUE ses propres connexions — sauf s'il voit celles de tous.
 */
class Connections extends Component
{
    public function revoke(string $clientId, string $userId): void
    {
        $me = auth()->user();
        $all = McpAccess::canManageAllConnections($me);
        abort_unless($all || McpAccess::canConnect($me), 403);
        // strtolower : sur SQL Server, oauth_access_tokens.user_id est un
        // uniqueidentifier, rendu en MAJUSCULES, alors que users.id est en
        // minuscules. Sans ça, chacun se verrait refuser ses propres connexions.
        abort_unless($all || strtolower($userId) === strtolower((string) $me->getKey()), 403);
        abort_unless(McpClient::isMcpClient($clientId), 404);

        DB::transaction(function () use ($clientId, $userId) {
            $tokenIds = DB::table('oauth_access_tokens')
                ->where('client_id', $clientId)
                ->where('user_id', $userId)
                ->pluck('id')
                ->all();

            DB::table('oauth_access_tokens')->whereIn('id', $tokenIds)->update(['revoked' => true, 'updated_at' => now()]);
            DB::table('oauth_refresh_tokens')->whereIn('access_token_id', $tokenIds)->update(['revoked' => true]);
        });

        app(McpLogger::class)->record(request(), 'connection.revoke', [
            'user_id' => (string) $me->getKey(),
            'oauth_client_id' => $clientId,
            'request' => json_encode(['revoked_user_id' => $userId]),
            'http_status' => 200,
        ]);
    }

    /**
     * Pentest V5 : approuver un client MCP en attente. Réservé à ceux qui
     * voient toutes les connexions (MCP JOURNAL), revérifié à chaque appel.
     */
    public function approve(string $clientId): void
    {
        $me = auth()->user();
        abort_unless(McpAccess::canManageAllConnections($me), 403);

        $client = McpClient::where('oauth_client_id', $clientId)->firstOrFail();
        if ($client->isApproved()) {
            return;
        }

        $client->forceFill(['approved_at' => now(), 'approved_by' => (string) $me->getKey()])->save();

        $this->audit('client.approve', $clientId);
    }

    /**
     * Refuser un client en attente : client OAuth révoqué (Passport ne lui
     * délivre plus rien), jetons éventuels révoqués, client retiré de la liste.
     */
    public function reject(string $clientId): void
    {
        $me = auth()->user();
        abort_unless(McpAccess::canManageAllConnections($me), 403);

        $client = McpClient::where('oauth_client_id', $clientId)->firstOrFail();
        abort_if($client->isApproved(), 422, 'Client déjà approuvé : utilisez « Supprimer ».');

        $this->deleteClient($client);

        $this->audit('client.reject', $clientId);
    }

    /**
     * Supprimer un client DÉJÀ approuvé : mêmes effets que le refus. « Retirer »
     * ne coupe que les jetons d'un utilisateur ; le client restait approuvé et
     * un nouveau lien de consentement fonctionnait encore. Il fallait ce
     * bouton pour écarter le client « Pentest Panelys », approuvé d'office par
     * la migration parce qu'il avait servi (vérification du 11/12/2026).
     */
    public function remove(string $clientId): void
    {
        $me = auth()->user();
        abort_unless(McpAccess::canManageAllConnections($me), 403);

        $client = McpClient::where('oauth_client_id', $clientId)->firstOrFail();
        abort_unless($client->isApproved(), 422, 'Client en attente : utilisez « Refuser ».');

        $this->deleteClient($client);

        $this->audit('client.remove', $clientId);
    }

    /**
     * Client OAuth révoqué (Passport ne lui délivre plus rien), tous ses jetons
     * révoqués, client retiré de la liste MCP.
     */
    private function deleteClient(McpClient $client): void
    {
        $clientId = (string) $client->oauth_client_id;

        // Sous-requête plutôt que la liste des identifiants : un client très
        // utilisé dépasserait la limite de 2 100 paramètres de SQL Server.
        DB::transaction(function () use ($client, $clientId) {
            DB::table('oauth_refresh_tokens')
                ->whereIn('access_token_id', function ($q) use ($clientId) {
                    $q->select('id')->from('oauth_access_tokens')->where('client_id', $clientId);
                })
                ->update(['revoked' => true]);
            DB::table('oauth_access_tokens')->where('client_id', $clientId)->update(['revoked' => true, 'updated_at' => now()]);
            DB::table('oauth_clients')->where('id', $clientId)->update(['revoked' => true, 'updated_at' => now()]);
            $client->delete();
        });
    }

    private function audit(string $event, string $clientId): void
    {
        app(McpLogger::class)->record(request(), $event, [
            'user_id' => (string) auth()->user()->getKey(),
            'oauth_client_id' => $clientId,
            'http_status' => 200,
        ]);
    }

    public function render()
    {
        $me = auth()->user();
        $all = McpAccess::canManageAllConnections($me);
        abort_unless($all || McpAccess::canConnect($me), 403);

        $rows = DB::table('oauth_access_tokens as t')
            ->join('mcp_clients as c', 'c.oauth_client_id', '=', 't.client_id')
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->leftJoin('oauth_refresh_tokens as r', 'r.access_token_id', '=', 't.id')
            ->where(function ($q) {
                $q->where('t.revoked', false)->orWhere('r.revoked', false);
            })
            ->when(! $all, function ($q) use ($me) {
                $q->where('t.user_id', (string) $me->getKey());
            })
            ->groupBy('t.client_id', 't.user_id', 'c.client_name', 'c.last_authorized_at', 'u.username')
            ->selectRaw('t.client_id, t.user_id, c.client_name, c.last_authorized_at, u.username, MAX(t.created_at) as last_token_at')
            ->orderByDesc('last_token_at')
            ->get();

        $pending = $all
            ? McpClient::pending()->with('oauthClient')->orderByDesc('created_at')->get()
            : collect();

        // Tous les clients approuvés, même sans jeton actif : « Supprimer » doit
        // rester possible une fois les jetons expirés.
        $approved = $all
            ? McpClient::whereNotNull('approved_at')->with('oauthClient')->orderByDesc('approved_at')->get()
            : collect();

        return view('livewire.mcp.connections', ['rows' => $rows, 'all' => $all, 'pending' => $pending, 'approved' => $approved]);
    }
}
