<?php

namespace App\Http\Livewire\Mcp;

use App\Models\McpLog;
use App\Support\McpAccess;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * ============================================================================
 *  LE JOURNAL MCP (permission MCP JOURNAL)
 * ============================================================================
 *
 * Lecture seule : filtres (utilisateur, outil, événement, dates, erreurs) et, au
 * clic sur une ligne, la demande et la réponse complètes.
 *
 * ⚠️ Les réponses contiennent des données personnelles en clair : la permission
 * est revérifiée à chaque rendu et à chaque ouverture de détail.
 */
class Journal extends Component
{
    use WithPagination;

    public string $username = '';
    public string $tool = '';
    public string $event = '';
    public string $from = '';
    public string $to = '';
    public bool $errorsOnly = false;

    public ?int $openId = null;

    protected $queryString = ['username', 'tool', 'event', 'from', 'to', 'errorsOnly'];

    public function updating(): void
    {
        $this->resetPage();
    }

    public function open(int $id): void
    {
        abort_unless(McpAccess::canReadJournal(auth()->user()), 403);
        $this->openId = $this->openId === $id ? null : $id;
    }

    public function render()
    {
        abort_unless(McpAccess::canReadJournal(auth()->user()), 403);

        $logs = McpLog::query()
            ->with('user:id,username')
            ->when($this->username !== '', function ($q) {
                $q->whereHas('user', function ($u) {
                    $u->where('username', 'like', '%' . $this->username . '%');
                });
            })
            ->when($this->tool !== '', function ($q) {
                $q->where('tool', $this->tool);
            })
            ->when($this->event !== '', function ($q) {
                $q->where('event', $this->event);
            })
            ->when($this->from !== '', function ($q) {
                $q->where('created_at', '>=', $this->from . ' 00:00:00');
            })
            ->when($this->to !== '', function ($q) {
                $q->where('created_at', '<=', $this->to . ' 23:59:59');
            })
            ->when($this->errorsOnly, function ($q) {
                $q->where('is_error', true);
            })
            ->orderByDesc('id')
            ->paginate(50, ['id', 'created_at', 'user_id', 'ip', 'event', 'jsonrpc_method', 'tool', 'http_status', 'is_error', 'rows', 'duration_ms', 'proposal_id']);

        $detail = $this->openId !== null ? McpLog::find($this->openId) : null;

        return view('livewire.mcp.journal', ['logs' => $logs, 'detail' => $detail]);
    }
}
