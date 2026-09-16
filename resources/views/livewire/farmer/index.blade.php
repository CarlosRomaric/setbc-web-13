<div class="py-4">
    <div class="flex justify-end pt-2 pb-4 gap-2">
        {{--
            🐞 CE BOUTON N'EXISTAIT PAS, ET L'EXPORT ÉTAIT DONC INATTEIGNABLE.

            FarmerTable::exportSelected() et ExportFarmerDataJob existaient bien,
            mais rien ne les appelait : l'entrée « Exporter en EXCEL » de
            $bulkActions était commentée, et aucun bouton n'émettait
            « triggerExport ». La fonctionnalité était complète… et sans porte
            d'entrée.

            Même dispositif que les écrans Coopératives et Délégations régionales,
            juste à côté : un bouton qui émet l'événement, le tableau qui l'écoute
            et ouvre la fenêtre d'export avec le contexte des filtres.
        --}}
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

        @canany(['PRODUCTEUR AJOUT'])
        <a onclick="Livewire.emit('openModal', 'farmer.create-farmer')" class="btn-primary">Ajouter un producteur  <i class="fa fa-plus" ></i></a>
        @endcanany
    </div>
    {{--
        La recherche multicritère, à la place de la case de recherche du tableau
        (FarmerTable::$showSearch = false). Même dispositif que l'historique des
        achats — voir backend/purchase/index.blade.php.
    --}}
    @livewire('farmer.advanced-farmer-filter')

    @livewire('farmer.farmer-table')
</div>
