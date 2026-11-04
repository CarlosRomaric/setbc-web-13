<div>
    @if ($rows->isEmpty())
        <p class="text-sm text-gray-600">Aucune connexion Claude ouverte{{ $all ? '' : ' à votre nom' }}.</p>
    @else
        <table class="min-w-full bg-white text-sm">
            <thead>
                <tr class="text-left border-b">
                    @if ($all)<th class="p-2">Utilisateur</th>@endif
                    <th class="p-2">Client</th>
                    <th class="p-2">Dernière connexion</th>
                    <th class="p-2">Dernier jeton</th>
                    <th class="p-2"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr class="border-b" wire:key="{{ $row->client_id }}-{{ $row->user_id }}">
                        @if ($all)<td class="p-2">{{ $row->username }}</td>@endif
                        <td class="p-2">{{ $row->client_name }}</td>
                        <td class="p-2">{{ $row->last_authorized_at ? \Illuminate\Support\Carbon::parse($row->last_authorized_at)->format('d/m/Y H:i') : '—' }}</td>
                        <td class="p-2">{{ \Illuminate\Support\Carbon::parse($row->last_token_at)->format('d/m/Y H:i') }}</td>
                        <td class="p-2 text-right">
                            <button class="btn-primary" style="cursor:pointer;"
                                    onclick="confirm('Retirer cet accès ? Claude devra se reconnecter.') || event.stopImmediatePropagation()"
                                    wire:click="revoke('{{ $row->client_id }}', '{{ $row->user_id }}')">
                                Retirer
                            </button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
