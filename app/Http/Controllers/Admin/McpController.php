<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\McpProposal;
use App\Services\Mcp\ProposalService;
use App\Support\McpAccess;

/**
 * ============================================================================
 *  LES PAGES DU BACK-OFFICE DU SERVEUR MCP
 * ============================================================================
 *
 * - « Connexions MCP » : les accès Claude ouverts au nom de l'utilisateur, avec
 *   un bouton pour les retirer. Chacun voit les siens ; un porteur de MCP JOURNAL
 *   les voit tous.
 * - « Journal MCP » : chaque demande et chaque réponse (permission MCP JOURNAL).
 * - « Proposition MCP » : la page où l'auteur d'une correction proposée par
 *   Claude la relit, puis la confirme ou l'annule (lien rendu à Claude).
 *
 * ⚠️ La porte est ici ET dans les composants Livewire, qui reçoivent leurs
 * propres requêtes sans repasser par ces routes (même piège que pour les Frais).
 */
class McpController extends Controller
{
    public function connections()
    {
        abort_unless(McpAccess::canConnect(auth()->user()) || McpAccess::canManageAllConnections(auth()->user()), 403);

        return view('backend.mcp.connections');
    }

    public function journal()
    {
        abort_unless(McpAccess::canReadJournal(auth()->user()), 403);

        return view('backend.mcp.journal');
    }

    public function proposal(string $id)
    {
        $proposal = McpProposal::findOrFail($id);
        abort_unless(ProposalService::canView(auth()->user(), $proposal), 403);

        return view('backend.mcp.proposal', ['proposalId' => $proposal->id]);
    }
}
