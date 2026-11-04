<div>
    <div class="flex flex-wrap gap-2 mb-4 text-sm">
        <input type="text" wire:model.debounce.500ms="username" placeholder="Utilisateur" class="border rounded p-1">
        <select wire:model="tool" class="border rounded p-1">
            <option value="">Tous les outils</option>
            <option value="setbc_guide">setbc_guide</option>
            <option value="run_select">run_select</option>
            <option value="redis_inspect">redis_inspect</option>
            <option value="propose_redis_change">propose_redis_change</option>
            <option value="propose_write">propose_write</option>
        </select>
        <select wire:model="event" class="border rounded p-1">
            <option value="">Tous les événements</option>
            @foreach (['rpc', 'auth.refused', 'throttled', 'oauth.register', 'oauth.authorize', 'oauth.denied', 'oauth.token', 'connection.revoke', 'proposal.confirm', 'proposal.cancel'] as $e)
                <option value="{{ $e }}">{{ $e }}</option>
            @endforeach
        </select>
        <input type="date" wire:model="from" class="border rounded p-1">
        <input type="date" wire:model="to" class="border rounded p-1">
        <label class="flex items-center gap-1"><input type="checkbox" wire:model="errorsOnly"> Erreurs seulement</label>
    </div>

    <table class="min-w-full bg-white text-sm">
        <thead>
            <tr class="text-left border-b">
                <th class="p-2">Date</th>
                <th class="p-2">Utilisateur</th>
                <th class="p-2">Événement</th>
                <th class="p-2">Méthode / outil</th>
                <th class="p-2">HTTP</th>
                <th class="p-2">Lignes</th>
                <th class="p-2">Durée</th>
                <th class="p-2">IP</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($logs as $log)
                <tr class="border-b cursor-pointer {{ $log->is_error ? 'bg-red-50' : '' }}" wire:key="log-{{ $log->id }}" wire:click="open({{ $log->id }})">
                    <td class="p-2 whitespace-nowrap">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                    <td class="p-2">{{ optional($log->user)->username ?? '—' }}</td>
                    <td class="p-2">{{ $log->event }}</td>
                    <td class="p-2">{{ $log->jsonrpc_method }}{{ $log->tool ? ' · ' . $log->tool : '' }}</td>
                    <td class="p-2">{{ $log->http_status }}</td>
                    <td class="p-2">{{ $log->rows }}</td>
                    <td class="p-2">{{ $log->duration_ms !== null ? $log->duration_ms . ' ms' : '' }}</td>
                    <td class="p-2">{{ $log->ip }}</td>
                </tr>
                @if ($detail && $detail->id === $log->id)
                    <tr class="border-b">
                        <td colspan="8" class="p-2" style="background:#f9fafb;">
                            <p class="font-bold">Demande</p>
                            <pre class="text-xs whitespace-pre-wrap break-all">{{ $detail->request }}</pre>
                            <p class="font-bold mt-2">Réponse</p>
                            <pre class="text-xs whitespace-pre-wrap break-all">{{ $detail->response }}</pre>
                            <p class="text-xs text-gray-500 mt-2">Client OAuth {{ $detail->oauth_client_id }} · jeton {{ $detail->token_id }} · {{ $detail->user_agent }}</p>
                        </td>
                    </tr>
                @endif
            @endforeach
        </tbody>
    </table>

    <div class="mt-4">{{ $logs->links() }}</div>
</div>
