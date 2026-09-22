<div class="py-4">

    {{-- Actions bar --}}
    <div class="flex justify-end pt-2 pb-4 gap-2">
        <button
            onclick="Livewire.emit('triggerExport')"
            type="button"
            class="inline-flex items-center px-6 py-3 text-sm font-bold whitespace-nowrap text-white transition-all duration-200 rounded-md shadow-sm btn-green hover:bg-white hover:text-[#678635] hover:border-[#678635] border border-gray-400 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2"
        >
            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
            </svg>
            Exporter
        </button>
        @canany(['CHARGEMENT AJOUT'])
            <a onclick="Livewire.emit('openModal', 'chargement.create-chargement')" class="btn-primary" title="Chargement constitué par le scan du magasinier">Nouveau chargement  <i class="fa fa-plus"></i></a>
        @endcanany
        {{--
            ⚠️ LE BOUTON « CONSTITUER DEPUIS LES ACHATS » A ÉTÉ RETIRÉ D'ICI.

            Il ouvrait l'écran SANS chargement, c'est-à-dire en mode création :
            on saisissait l'en-tête et on choisissait les sacs d'un seul geste.
            Le parcours retenu passe désormais par « Nouveau chargement », puis
            par l'action « Compléter depuis les achats » proposée sur la ligne du
            chargement encore vide (voir ChargementTable).

            ⚠️ NE PAS LE REMETTRE SANS DÉCIDER DU SORT DE LA ROUTE. Elle accepte
            toujours d'être appelée sans chargement — voir
            ChargementController::depuisAchats() — et reste donc joignable par son
            URL pour qui détient la permission. Le bouton parti, c'est le seul
            reste du mode création.
        --}}
    </div>

    {{-- Filter bar --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-6 py-5 mb-5">
        <div class="flex items-center gap-2 mb-4 pb-3 border-b border-gray-100">
            <span class="flex items-center justify-center w-7 h-7 rounded-lg" style="background-color: #f0f5e8;">
                <i class="fa fa-filter text-xs" style="color: #678635;"></i>
            </span>
            <span class="text-xs font-bold uppercase tracking-widest" style="color: #063844;">Filtres</span>
        </div>
        <div class="flex flex-wrap gap-8">
            @livewire('chargement.dropdown-status-component')
            <div class="w-px bg-gray-100 self-stretch"></div>
            @livewire('chargement.dropdown-year-component')
        </div>
    </div>

    @livewire('chargement.chargement-table')
</div>
