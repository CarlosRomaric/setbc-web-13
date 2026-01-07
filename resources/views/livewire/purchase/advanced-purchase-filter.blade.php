<div class="my-5 max-w-7xl" x-data="{ showFilterMenu: false }">
    <!-- Menu déroulant personnalisé avec des divs -->
    <div class="relative mb-4">
        {{-- <label class="block mb-2 text-sm font-bold text-gray-700">
            Sélectionnez les critères de recherche
        </label> --}}

        <div
            @click="showFilterMenu = !showFilterMenu"
            class="flex items-center justify-between block w-64 px-3 py-2 text-gray-700 bg-gray-100 border rounded cursor-pointer form-control"
        >
            <span>Rechercher</span>
            <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
            </svg>
        </div>

        <div
            x-show="showFilterMenu"
            @click.away="showFilterMenu = false"
            class="absolute z-10 w-full mt-1 overflow-auto bg-white border border-gray-200 rounded-md shadow-lg max-h-60"
        >
            @foreach(array_diff_key($availableFilters, array_flip($activeFilters)) as $key => $label)
                <div
                    @click="
                        $wire.call('addFilter', '{{ $key }}');
                        showFilterMenu = false;
                    "
                    class="w-64 px-4 py-2 border-b border-gray-100 cursor-pointer hover:bg-gray-100 last:border-b-0"
                >
                    {{ $label }}
                </div>
            @endforeach
        </div>
    </div>

    <!-- Filtres actifs -->
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
        @foreach($activeFilters as $filter)
            <div class="p-4 border rounded bg-gray-50">
                <div class="flex items-center justify-between mb-2">
                    <label class="block text-sm font-bold text-gray-700">
                        {{ $availableFilters[$filter] }}
                    </label>
                    <button
                        wire:click="removeFilter('{{ $filter }}')"
                        class="text-red-500 hover:text-red-700"
                    >
                        ✕
                    </button>
                </div>

                <input
                    type="text"
                    wire:model="filterValues.{{ $filter }}"
                    placeholder="Entrez {{ strtolower($availableFilters[$filter]) }}"
                    class="block w-full px-3 py-2 text-gray-700 bg-white border rounded form-control"
                >
            </div>
        @endforeach
    </div>

    <div class="flex mt-4 space-x-2">
        <button
            wire:click="applyFilters"
            class="px-4 py-2 font-bold text-white bg-green-500 rounded hover:bg-green-700"
            type="button"
        >
           Valider
        </button>

        <button
            wire:click="resetFilters"
            class="px-4 py-2 font-bold text-white bg-gray-500 rounded hover:bg-gray-700"
            type="button"
        >
            Réinitialiser
        </button>
    </div>
</div>

@push('scripts')
<script>
    // Assurez-vous que AlpineJS est chargé
    document.addEventListener('livewire:load', function () {
        window.livewire.on('applyAdvancedFilters', (filters) => {
            // Gérer l'application des filtres
        });
    });
</script>
@endpush>

