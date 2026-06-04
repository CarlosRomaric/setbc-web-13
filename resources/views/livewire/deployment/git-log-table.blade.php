<div>
    <div class="flex items-center gap-3 mb-4">
        <div class="relative flex-1 max-w-md">
            <input
                type="text"
                wire:model.debounce.300ms="search"
                placeholder="Rechercher par message, auteur ou hash..."
                class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-md text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
            />
            <svg class="absolute left-3 top-2.5 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/>
            </svg>
        </div>
        <div class="flex justify-end">
        <button wire:click="loadLog" wire:loading.attr="disabled" type="button"
            class="inline-flex items-center px-4 py-2 text-sm font-medium text-white rounded-md shadow-sm btn-primary hover:bg-white hover:text-[#1d2939] border border-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:opacity-50 disabled:cursor-wait">
            <svg wire:loading.remove wire:target="loadLog" class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
            </svg>
            <svg wire:loading wire:target="loadLog" class="animate-spin w-4 h-4 mr-2" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
            </svg>
            <span wire:loading.remove wire:target="loadLog">Actualiser</span>
            <span wire:loading wire:target="loadLog">Chargement...</span>
        </button>
        </div>
    </div>

    @if($error)
        <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
            {{ $error }}
        </div>
    @endif

    <div class="overflow-x-auto rounded-lg shadow">
        <table class="min-w-full divide-y divide-gray-200 bg-white text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600 uppercase tracking-wider">Commit</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600 uppercase tracking-wider">Date</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600 uppercase tracking-wider">Auteur</th>
                    <th class="px-4 py-3 text-left font-semibold text-gray-600 uppercase tracking-wider">Message</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($filteredCommits as $commit)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-mono text-xs text-gray-500">
                            {{ substr($commit['hash'], 0, 8) }}
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap text-gray-700">
                            {{ $commit['date'] }}
                        </td>
                        <td class="px-4 py-3 text-gray-700">
                            <div>{{ $commit['author'] }}</div>
                            <div class="text-xs text-gray-400">{{ $commit['email'] }}</div>
                        </td>
                        <td class="px-4 py-3 text-gray-800">
                            {{ $commit['message'] }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-6 text-center text-gray-400">Aucun commit trouvé.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
