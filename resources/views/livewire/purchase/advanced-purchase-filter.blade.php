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
            class="absolute z-10 w-64 mt-1 overflow-auto bg-white border border-gray-200 rounded-md shadow-lg max-h-60"
        >
            @if(count($activeFilters) >= 4)
                <div class="w-64 px-4 py-2 italic text-gray-500">
                    Maximum de 4 filtres atteint
                </div>
            @else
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
            @endif
        </div>
    </div>

    <!-- Filtres actifs -->
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
        @foreach(array_slice($activeFilters, 0, 4) as $filter)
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

                @if($filter === 'type_achat')
                    <select
                        wire:model="filterValues.{{ $filter }}"
                        class="block w-full px-3 py-2 text-gray-700 bg-white border rounded form-control"
                    >
                        <option value="TOUT">TOUT</option>
                        <option value="VENTE DIRECTE">VENTE DIRECTE</option>
                        <option value="DEPOT VENTE">DEPOT VENTE</option>
                        <option value="PAIEMENT EN ATTENTE">PAIEMENT EN ATTENTE</option>
                        <option value="PAIEMENT EFFECTUÉ">PAIEMENT EFFECTUÉ</option>
                        <option value="PAIEMENT NON EFFECTUÉ">PAIEMENT NON EFFECTUÉ</option>
                    </select>
                @elseif($filter === 'mode_paiement')
                    <select
                        wire:model="filterValues.{{ $filter }}"
                        class="block w-full px-3 py-2 text-gray-700 bg-white border rounded form-control"
                    >
                        <option value="">TOUT</option>
                        <option value="MOBILE_MONEY">Mobile Money</option>
                        <option value="DIRECT">Direct</option>
                    </select>
                @elseif($filter === 'periode')
                    <div class="space-y-2">
                        <div>
                            <label class="block mb-1 text-xs text-gray-600">Date de début</label>
                            <input
                                type="date"
                                wire:model="filterValues.{{ $filter }}.start"
                                class="block w-full px-3 py-2 text-sm text-gray-700 bg-white border rounded form-control"
                                max="{{ date('Y-m-d') }}"
                            >
                        </div>
                        <div>
                            <label class="block mb-1 text-xs text-gray-600">Date de fin</label>
                            <input
                                type="date"
                                wire:model="filterValues.{{ $filter }}.end"
                                class="block w-full px-3 py-2 text-sm text-gray-700 bg-white border rounded form-control"
                                max="{{ date('Y-m-d') }}"
                            >
                        </div>
                        @if(isset($filterValues[$filter]['start']) && isset($filterValues[$filter]['end']))
                            @if($filterValues[$filter]['start'] > $filterValues[$filter]['end'])
                                <p class="mt-1 text-xs text-red-600">
                                    ⚠ La date de début doit être antérieure à la date de fin
                                </p>
                            @endif
                        @endif
                    </div>
                @else
                    <input
                        type="text"
                        wire:model="filterValues.{{ $filter }}"
                        placeholder="Entrez {{ strtolower($availableFilters[$filter]) }}"
                        class="block w-full px-3 py-2 text-gray-700 bg-white border rounded form-control"
                        @if(in_array($filter, ['delegue_telephone', 'producteur_telephone'])) onkeypress="return allowOnlyNumbers(event)" @endif
                    >
                @endif
            </div>
        @endforeach

        @if(count($activeFilters) > 4)
            <div class="p-4 text-center border rounded bg-yellow-50">
                <p class="text-sm text-gray-600">{{ count($activeFilters) - 4 }} autres filtres sont masqués</p>
            </div>
        @endif
    </div>

    <div class="flex mt-4 space-x-2">
        <button
            wire:click="applyFilters"
            wire:loading.attr="disabled"
            class="px-4 py-2 font-bold text-white btn-green border rounded hover:bg-gray-100 hover:text-[#678635] hover:border-[#678635] transition-colors duration-200"
            style="background-color: #678635; border-color: #678635;"
            type="button"
        >
            <span wire:loading.remove wire:target="applyFilters">Valider</span>
            <span wire:loading wire:target="applyFilters">
                <svg class="w-4 h-4 mx-auto animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
            </span>
        </button>

        <button
            wire:click="resetFilters"
            wire:loading.attr="disabled"
            class="px-4 py-2 font-bold text-white bg-gray-500 rounded hover:bg-gray-700"
            type="button"
        >
            <span wire:loading.remove wire:target="resetFilters">Réinitialiser</span>
            <span wire:loading wire:target="resetFilters">
                <svg class="w-4 h-4 mx-auto animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
            </span>
        </button>


    </div>
</div>

@push('scripts')
<script>
    // Fonction pour ne permettre que les chiffres
    function allowOnlyNumbers(event) {
        const charCode = event.which ? event.which : event.keyCode;
        if (charCode > 31 && (charCode < 48 || charCode > 57)) {
            event.preventDefault();
            return false;
        }
        return true;
    }

    // Assurez-vous que AlpineJS est chargé
    document.addEventListener('livewire:load', function () {
        window.livewire.on('applyAdvancedFilters', (filters) => {
            // Gérer l'application des filtres
        });
    });
</script>
@endpush
