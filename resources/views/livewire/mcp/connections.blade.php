<div>
    @if ($all && $pending->isNotEmpty())
        <h3 class="text-base font-semibold mb-2">Clients en attente d'approbation</h3>
        <p class="text-sm text-gray-600 mb-2">N'approuvez qu'une installation de Claude que vous reconnaissez. En cas de doute, refusez : la personne pourra recommencer.</p>
        <table class="min-w-full bg-white text-sm mb-6">
            <thead>
                <tr class="text-left border-b">
                    <th class="p-2">Nom déclaré</th>
                    <th class="p-2">Adresses de retour</th>
                    <th class="p-2">Enregistré depuis</th>
                    <th class="p-2">Date</th>
                    <th class="p-2"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($pending as $client)
                    <tr class="border-b" wire:key="pending-{{ $client->oauth_client_id }}">
                        <td class="p-2">{{ $client->client_name }}</td>
                        <td class="p-2" style="word-break:break-all;">{{ optional($client->oauthClient)->redirect }}</td>
                        <td class="p-2">{{ $client->registered_ip }}<br><span class="text-gray-500">{{ \Illuminate\Support\Str::limit($client->registered_user_agent, 60) }}</span></td>
                        <td class="p-2">{{ optional($client->created_at)->format('d/m/Y H:i') }}</td>
                        <td class="p-2 text-right" style="white-space:nowrap;">
                            <button class="btn-primary" style="cursor:pointer;"
                                    onclick="confirm('Approuver ce client ? Les porteurs de MCP ACCES pourront s\'y connecter.') || event.stopImmediatePropagation()"
                                    wire:click="approve('{{ $client->oauth_client_id }}')">
                                Approuver
                            </button>
                            <button class="btn-primary" style="cursor:pointer; background:#6b7280;"
                                    onclick="confirm('Refuser et supprimer ce client ?') || event.stopImmediatePropagation()"
                                    wire:click="reject('{{ $client->oauth_client_id }}')">
                                Refuser
                            </button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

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

    @if ($all && $approved->isNotEmpty())
        <h3 class="text-base font-semibold mt-6 mb-2">Clients approuvés</h3>
        <p class="text-sm text-gray-600 mb-2">Supprimer un client coupe toutes ses connexions et empêche toute nouvelle autorisation. Pour un client légitime, l'utilisateur devra le réenregistrer et le faire approuver.</p>
        <table class="min-w-full bg-white text-sm">
            <thead>
                <tr class="text-left border-b">
                    <th class="p-2">Nom déclaré</th>
                    <th class="p-2">Adresses de retour</th>
                    <th class="p-2">Approuvé le</th>
                    <th class="p-2">Dernière connexion</th>
                    <th class="p-2"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($approved as $client)
                    <tr class="border-b" wire:key="approved-{{ $client->oauth_client_id }}">
                        <td class="p-2">{{ $client->client_name }}</td>
                        <td class="p-2" style="word-break:break-all;">{{ optional($client->oauthClient)->redirect }}</td>
                        <td class="p-2">{{ optional($client->approved_at)->format('d/m/Y H:i') }}</td>
                        <td class="p-2">{{ $client->last_authorized_at ? \Illuminate\Support\Carbon::parse($client->last_authorized_at)->format('d/m/Y H:i') : '—' }}</td>
                        <td class="p-2 text-right">
                            <button class="btn-primary" style="cursor:pointer; background:#b91c1c;"
                                    onclick="confirm('Supprimer ce client ? Toutes ses connexions sont coupées et il ne pourra plus être autorisé.') || event.stopImmediatePropagation()"
                                    wire:click="remove('{{ $client->oauth_client_id }}')">
                                Supprimer
                            </button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
