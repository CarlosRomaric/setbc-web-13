<div>
    {{-- La recherche. Pas de tri à choisir : la liste va toujours du guide le
         plus récemment déposé au plus ancien, ce qu'on vient chercher dans la
         quasi-totalité des cas. --}}
    <div class="w-full sm:w-80 mb-4">
        <input type="text" wire:model.debounce.300ms="search"
               placeholder="Rechercher un guide…"
               class="block w-full px-4 py-2 leading-tight text-gray-700 bg-gray-100 border rounded appearance-none focus:outline-none focus:bg-white">
    </div>

    @if ($guides->isEmpty())
        {{-- Deux situations très différentes derrière une liste vide, et il faut
             les distinguer : un dossier sans guide, ou une recherche qui ne
             trouve rien. Le même message pour les deux laisserait quelqu'un
             conclure qu'aucun guide n'existe alors qu'il a juste mal tapé. --}}
        <div class="p-8 text-center bg-white rounded shadow">
            <i class="text-gray-400 fa fa-file-pdf-o fa-2x" aria-hidden="true"></i>
            @if (trim($search) !== '')
                <p class="mt-3 text-gray-600">Aucun guide ne correspond à « {{ $search }} ».</p>
                <button type="button" wire:click="$set('search', '')" class="mt-2 text-sm text-gray-500 underline">
                    Effacer la recherche
                </button>
            @else
                <p class="mt-3 text-gray-600">Aucun guide n'est disponible pour le moment.</p>
            @endif
        </div>
    @else
        <div class="overflow-x-auto bg-white rounded shadow">
            <table class="min-w-full">
                <thead>
                    <tr class="text-xs tracking-wide text-left text-gray-500 uppercase border-b">
                        <th class="px-4 py-3">Guide</th>
                        <th class="px-4 py-3">Taille</th>
                        <th class="px-4 py-3">Ajouté le</th>
                        <th class="px-4 py-3 text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($guides as $guide)
                        <tr class="border-b last:border-b-0 hover:bg-gray-50" wire:key="{{ $guide['file'] }}">
                            <td class="px-4 py-3">
                                <span class="flex items-center gap-2">
                                    <i class="text-red-600 fa fa-file-pdf-o" aria-hidden="true"></i>
                                    <span class="text-gray-800">{{ $guide['name'] }}</span>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-gray-500 whitespace-nowrap">{{ $guide['readable_size'] }}</td>
                            <td class="px-4 py-3 text-gray-500 whitespace-nowrap">
                                {{ $guide['modified_at']->format('d/m/Y') }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                {{-- target="_blank" : le PDF s'ouvre dans un nouvel
                                     onglet, la liste reste en place derrière. Sans
                                     ça, revenir à la liste demande un retour arrière
                                     et un rechargement complet de l'écran.

                                     rel="noopener" va avec target="_blank" : sans
                                     lui, la page ouverte garde une référence vers
                                     celle-ci et peut la faire naviguer ailleurs. --}}
                                <a href="{{ $guide['url'] }}" target="_blank" rel="noopener"
                                   class="inline-block btn-primary">
                                    Consulter <i class="fa fa-external-link" aria-hidden="true"></i>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
