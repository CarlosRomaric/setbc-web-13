<div>
    <div class="mb-4 p-4 rounded" style="background:#f2f5f6; border-left:4px solid #678635;">
        <p class="text-sm text-gray-700"><b>{{ $proposal->summary }}</b></p>
        <p class="text-sm text-gray-600 mt-2">
            Proposée par <b>{{ optional($proposal->user)->username }}</b> le {{ $proposal->created_at->format('d/m/Y H:i:s') }}
            — statut <b>{{ $proposal->status }}</b>
            @if ($proposal->status === 'pending')
                (expire à {{ $proposal->expires_at->format('H:i:s') }})
            @endif
        </p>
        @if ($proposal->kind === 'sql')
            <p class="text-sm text-gray-600 mt-2">
                Instructions SQL <b>déjà répétées</b> dans une transaction annulée : voici les lignes qu'elles changeront.
                À la confirmation, elles sont rejouées dans le même ordre ; si une seule change un autre nombre de lignes,
                <b>tout est annulé</b>.
            </p>
        @else
            <p class="text-sm text-gray-600 mt-2">
                Préfixe Redis de l'application : <code>{{ \App\Services\Mcp\RedisKeys::prefix() ?: '(aucun)' }}</code>.
                Les clés ci-dessous sont les clés <b>réelles</b>, telles que redis-cli les montre.
            </p>
        @endif
    </div>

    @if ($message)
        <div class="mb-4 p-3 rounded bg-yellow-50 text-sm">{{ $message }}</div>
    @endif

    @if ($proposal->kind === 'sql')
        @foreach ($proposal->rehearsal as $i => $r)
            <div class="mb-3 p-3 bg-white rounded border text-sm">
                <p>
                    <b>{{ $i + 1 }}.</b>
                    {{ ['insert' => 'Ajout', 'update' => 'Modification', 'delete' => 'Suppression'][$r['kind']] ?? $r['kind'] }}
                    dans <code>{{ $r['table'] }}</code> : <b>{{ $r['rows'] }}</b> ligne(s)
                </p>
                <pre class="text-xs bg-gray-50 border rounded p-2 mt-1 whitespace-pre-wrap">{{ $r['sql'] }}</pre>
                @foreach (['before' => 'Avant', 'after' => 'Après'] as $side => $label)
                    @if (! empty($r[$side]))
                        <p class="mt-2 text-gray-600">{{ $label }}
                            @if (count($r[$side]) > 50) (50 premières lignes sur {{ count($r[$side]) }}) @endif :</p>
                        <div style="overflow-x:auto;">
                            <table class="text-xs border mt-1">
                                <tr>@foreach ($r['columns'] as $column)<th class="border px-1 bg-gray-100">{{ $column }}</th>@endforeach</tr>
                                @foreach (array_slice($r[$side], 0, 50) as $row)
                                    <tr>@foreach ($row as $j => $cell)
                                        @php($changed = $side === 'after' && $r['kind'] === 'update' && ($r['before'][$loop->parent->index][$j] ?? null) !== $cell)
                                        <td class="border px-1" @if ($changed) style="background:#fef3c7;" @endif>{{ is_null($cell) ? 'NULL' : $cell }}</td>
                                    @endforeach</tr>
                                @endforeach
                            </table>
                        </div>
                    @endif
                @endforeach
            </div>
        @endforeach
    @else
    @foreach ($proposal->rehearsal as $i => $r)
        <div class="mb-3 p-3 bg-white rounded border text-sm">
            <p>
                <b>{{ $i + 1 }}.</b>
                @if ($r['operation']['action'] === 'delete_key')
                    Supprimer la clé
                @else
                    Retirer {{ count($r['before']['members_present']) }} scellé(s) de
                @endif
                <code>{{ $r['before']['physical_key'] }}</code>
                ({{ $r['before']['type'] }}, {{ $r['before']['size'] ?? '?' }} élément(s) aujourd'hui)
            </p>
            @if (! empty($r['before']['context']))
                <p class="text-gray-600">
                    @foreach ($r['before']['context'] as $k => $v) {{ $k }} : <b>{{ $v }}</b>@if (! $loop->last) · @endif @endforeach
                </p>
            @endif
            @if ($r['operation']['action'] === 'remove_members')
                <p class="mt-1">Scellés retirés : <code>{{ implode(', ', $r['before']['members_present']) }}</code></p>
                @if (! empty($r['before']['members_absent']))
                    <p class="text-gray-500">Déjà absents (ignorés) : {{ implode(', ', $r['before']['members_absent']) }}</p>
                @endif
            @elseif (! empty($r['before']['preview']))
                <p class="mt-1 text-gray-600">Contenu actuel :
                    <code>{{ is_array($r['before']['preview']) ? implode(', ', $r['before']['preview']) : $r['before']['preview'] }}</code></p>
            @endif
        </div>
    @endforeach
    @endif

    @if (! empty($proposal->side_effects))
        <div class="mb-3 text-sm">
            <b>{{ $proposal->kind === 'sql' ? 'À faire en dehors de la base' : 'À faire en dehors de Redis' }} :</b>
            <ul class="list-disc ml-6">
                @foreach ($proposal->side_effects as $effect)<li>{{ $effect }}</li>@endforeach
            </ul>
        </div>
    @endif

    @if ($proposal->result)
        <pre class="text-xs bg-white border rounded p-2 whitespace-pre-wrap">{{ json_encode($proposal->result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
    @endif

    @if ($canDecide)
        <div class="flex gap-2 mt-4">
            <button class="btn-primary" style="cursor:pointer;" wire:click="confirm" wire:loading.attr="disabled"
                    onclick="confirm('Appliquer cette correction en production ?') || event.stopImmediatePropagation()">
                Confirmer
            </button>
            <button class="px-3 py-1 border rounded" wire:click="cancel" wire:loading.attr="disabled">Annuler</button>
        </div>
    @endif
</div>
