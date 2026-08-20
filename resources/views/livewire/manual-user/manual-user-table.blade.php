<div>
    {{-- Barre de recherche et tri. Sur une liste courte, la recherche sert
         surtout quand on connaît déjà le nom du manuel qu'on cherche. --}}
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <div class="relative w-full sm:w-80">
            <input type="text" wire:model.debounce.300ms="search"
                   placeholder="Rechercher un guide…"
                   class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-2 px-4 leading-tight focus:outline-none focus:bg-white">
        </div>

        <div class="flex items-center gap-2 text-sm">
            <span class="text-gray-500">Trier par</span>
            <button type="button" wire:click="sortBy('date')"
                    class="px-3 py-1 rounded border {{ $sort === 'date' ? 'bg-customPrimary-normal text-white border-customPrimary-normal' : 'bg-white text-gray-700 border-gray-300' }}">
                Date de dépôt
            </button>
            <button type="button" wire:click="sortBy('name')"
                    class="px-3 py-1 rounded border {{ $sort === 'name' ? 'bg-customPrimary-normal text-white border-customPrimary-normal' : 'bg-white text-gray-700 border-gray-300' }}">
                Nom
            </button>
        </div>
    </div>

    @if ($guides->isEmpty())
        {{-- Deux situations très différentes derrière une liste vide, et il faut
             les distinguer : un dossier sans guide, ou une recherche qui ne
             trouve rien. Le même message pour les deux laisserait quelqu'un
             conclure qu'aucun guide n'existe alors qu'il a juste mal tapé. --}}
        <div class="bg-white rounded shadow p-8 text-center">
            <i class="fa fa-file-pdf-o fa-2x text-gray-400" aria-hidden="true"></i>
            @if (trim($search) !== '')
                <p class="text-gray-600 mt-3">Aucun guide ne correspond à « {{ $search }} ».</p>
                <button type="button" wire:click="$set('search', '')" class="text-sm underline text-gray-500 mt-2">
                    Effacer la recherche
                </button>
            @else
                <p class="text-gray-600 mt-3">Aucun guide n'est disponible pour le moment.</p>
            @endif
        </div>
    @else
        <div class="bg-white rounded shadow overflow-x-auto">
            <table class="min-w-full">
                <thead>
                    <tr class="text-left text-xs uppercase tracking-wide text-gray-500 border-b">
                        <th class="px-4 py-3">Guide</th>
                        <th class="px-4 py-3">Taille</th>
                        <th class="px-4 py-3">Déposé le</th>
                        <th class="px-4 py-3 text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($guides as $guide)
                        <tr class="border-b last:border-b-0 hover:bg-gray-50" wire:key="{{ $guide['file'] }}">
                            <td class="px-4 py-3">
                                <span class="flex items-center gap-2">
                                    <i class="fa fa-file-pdf-o text-red-600" aria-hidden="true"></i>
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
                                   class="btn-primary inline-block">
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
