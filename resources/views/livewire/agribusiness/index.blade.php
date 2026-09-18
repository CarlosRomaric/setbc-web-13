<div class="py-4">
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
        @canany(['COOPERATIVE AJOUT'])
        <a onclick="Livewire.emit('openModal', 'agribusiness.create-agribusiness')" class="btn-primary">Ajouter une coopérative <i class="fa fa-plus"> </i> </a>
        @endcanany
    </div>
    {{--
        ⚠️ LA DÉLÉGATION PRÉSÉLECTIONNÉE VA AU PANNEAU, PLUS AU TABLEAU.

        Le panneau en fait un critère VISIBLE, affiché dans une carte que
        l'utilisateur peut retirer, et l'émet au montage pour que la liste parte
        déjà bornée. La poser dans le tableau la rendrait au contraire
        inamovible : il la réappliquerait à chaque requête, sans que rien à
        l'écran n'explique pourquoi la liste reste restreinte.

        C'est le chemin par lequel « Consulter les coopératives », depuis une
        délégation régionale, arrive préréglé — sans rien poser en session, donc
        sans rester collé à cette délégation sur les écrans suivants.
    --}}
    @livewire('agribusiness.advanced-agribusiness-filter', ['delegationPreselectionnee' => $delegationPreselectionnee])

    {{--
        ⚠️ LA DÉLÉGATION VA AUX DEUX COMPOSANTS, ET LES DEUX SONT NÉCESSAIRES.

        🐞 Elle n'allait qu'au panneau : la carte s'affichait bien, préremplie sur
        DALOA, et la liste rendait pourtant les 714 coopératives du pays. Le
        panneau ne peut pas filtrer le tableau au premier rendu — ce sont deux
        composants frères, et un événement émis au montage n'arrive qu'après.

        Le panneau la reçoit pour AFFICHER la carte ; le tableau la reçoit pour
        BORNER sa requête dès le premier rendu. Retirer l'un des deux paramètres
        ne casse rien de visible : soit la liste est juste sans que l'écran dise
        pourquoi, soit l'écran l'annonce sans que la liste suive.
    --}}
    @livewire('agribusiness.agribusiness-table', ['delegationPreselectionnee' => $delegationPreselectionnee])
</div>
