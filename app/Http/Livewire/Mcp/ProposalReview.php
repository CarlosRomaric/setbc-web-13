<?php

namespace App\Http\Livewire\Mcp;

use App\Models\McpProposal;
use App\Services\Mcp\ProposalService;
use Livewire\Component;
use RuntimeException;

/**
 * ============================================================================
 *  RELIRE, CONFIRMER OU ANNULER UNE CORRECTION PROPOSÉE PAR CLAUDE
 * ============================================================================
 *
 * Seul l'auteur de la proposition, porteur de MCP CONFIRMER, voit les boutons.
 * L'auteur sans cette permission, et tout porteur de MCP JOURNAL, peuvent la
 * consulter sans pouvoir en décider.
 *
 * ⚠️ SÉCURITÉ : les boutons envoient leurs propres requêtes Livewire, sans
 * repasser par la route : ProposalService revérifie l'auteur et la permission.
 */
class ProposalReview extends Component
{
    public string $proposalId;

    public ?string $message = null;

    public function mount(string $proposalId): void
    {
        $this->proposalId = $proposalId;
        $this->authorizeView();
    }

    public function confirm(ProposalService $service): void
    {
        $this->decide(function ($proposal) use ($service) {
            $done = $service->confirm(auth()->user(), $proposal, request());
            $this->message = $done->status === McpProposal::CONFIRMED
                ? 'Correction appliquée.'
                : 'Rien n\'a été appliqué comme prévu : ' . ($done->result['error'] ?? $done->status);
        });
    }

    public function cancel(ProposalService $service): void
    {
        $this->decide(function ($proposal) use ($service) {
            $service->cancel(auth()->user(), $proposal, request());
            $this->message = 'Proposition annulée. Rien n\'a été modifié.';
        });
    }

    public function render()
    {
        $proposal = $this->authorizeView();

        return view('livewire.mcp.proposal-review', [
            'proposal' => $proposal,
            'canDecide' => $proposal->isPending() && ProposalService::canDecide(auth()->user(), $proposal),
        ]);
    }

    private function decide(callable $action): void
    {
        $proposal = McpProposal::findOrFail($this->proposalId);
        abort_unless(ProposalService::canDecide(auth()->user(), $proposal), 403);

        try {
            $action($proposal);
        } catch (RuntimeException $e) {
            $this->message = $e->getMessage();
        }
    }

    private function authorizeView(): McpProposal
    {
        $proposal = McpProposal::findOrFail($this->proposalId);
        abort_unless(
            ProposalService::canView(auth()->user(), $proposal),
            403
        );

        return $proposal;
    }
}
