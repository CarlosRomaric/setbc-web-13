{{--
    LA RECHERCHE MULTICRITÈRE DES PRODUCTEURS.

    Calquée sur celle des achats (livewire/purchase/advanced-purchase-filter.blade.php) :
    même menu déroulant, même limite de 4 critères, mêmes boutons. Si vous modifiez
    l'un des deux écrans, regardez l'autre — ils doivent rester cohérents pour
    l'utilisateur, qui passe de l'un à l'autre.
--}}
<div class="my-5 max-w-7xl" x-data="{ showFilterMenu: false }">

    <div class="relative mb-4">
        <div
            @click="showFilterMenu = !showFilterMenu"
            class="flex items-center justify-between block w-64 px-3 py-2 text-gray-700 bg-gray-100 border rounded cursor-pointer form-control"
        >
            <span>Rechercher un producteur</span>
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
                @foreach(array_diff_key($this->criteresProposes(), array_flip($activeFilters)) as $key => $label)
                    {{--
                        LA PÉRIODE NE S'OUVRE QU'AVEC LA CAMPAGNE.

                        ⚠️ L'entrée reste VISIBLE, mais inerte et accompagnée de sa
                        raison. La retirer du menu poserait la question « où est
                        passée la recherche par période ? », à laquelle rien à
                        l'écran ne répondrait.

                        Le composant refuse de toute façon l'ajout côté serveur :
                        ceci n'est que la moitié visible de la règle.
                    --}}
                    @if($key === 'periode' && ! $this->periodeEstOuverte())
                        <div class="w-64 px-4 py-2 border-b border-gray-100 cursor-not-allowed last:border-b-0 bg-gray-50">
                            <span class="text-gray-400">{{ $label }}</span>
                            <p class="mt-1 text-xs text-gray-400">
                                Ajoutez d'abord le critère « Campagne »
                            </p>
                        </div>
                    @else
                        <div
                            @click="
                                $wire.call('addFilter', '{{ $key }}');
                                showFilterMenu = false;
                            "
                            class="w-64 px-4 py-2 border-b border-gray-100 cursor-pointer hover:bg-gray-100 last:border-b-0"
                        >
                            {{ $label }}
                        </div>
                    @endif
                @endforeach
            @endif
        </div>
    </div>

    <!-- Critères actifs -->
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
        @foreach(array_slice($activeFilters, 0, 4) as $filter)
            <div class="p-4 border rounded bg-gray-50">
                <div class="flex items-center justify-between mb-2">
                    <label class="block text-sm font-bold text-gray-700">
                        {{ $availableFilters[$filter] }}
                    </label>
                    <button wire:click="removeFilter('{{ $filter }}')" class="text-red-500 hover:text-red-700">
                        ✕
                    </button>
                </div>

                {{--
                    TROIS FORMES DE SAISIE, SELON LE CRITÈRE.

                    « Campagne » est une liste, « Période d'activité » une paire de
                    dates, tout le reste du texte libre. Les clés branchées ici
                    sont celles qu'AdvancedFarmerFilter documente ; en ajouter une
                    au composant sans la traiter ici la rendrait comme du texte.
                --}}
                @if($filter === 'delegation')
                    {{--
                        ⚠️ « selected » EST INDISPENSABLE ICI AUSSI, et son absence
                        ne casse rien : Livewire ne réécrit pas l'attribut dans le
                        HTML rendu côté serveur. Sans lui, la valeur retenue
                        disparaît visuellement au premier rafraîchissement alors
                        qu'elle continue de filtrer. Voir la note sur la campagne.
                    --}}
                    <select
                        wire:model="filterValues.delegation"
                        class="block w-full px-3 py-2 text-gray-700 bg-white border rounded form-control"
                    >
                        @foreach($this->optionsDelegations() as $valeur => $libelle)
                            <option
                                value="{{ $valeur }}"
                                {{ ($filterValues['delegation'] ?? '') == $valeur ? 'selected' : '' }}
                            >{{ $libelle }}</option>
                        @endforeach
                    </select>

                @elseif($filter === 'departement')
                    {{--
                        La liste vient du référentiel « departements », et se
                        réduit à la délégation choisie quand il y en a une.
                    --}}
                    <select
                        wire:model="filterValues.departement"
                        class="block w-full px-3 py-2 text-gray-700 bg-white border rounded form-control"
                    >
                        @foreach($this->optionsDepartements() as $valeur => $libelle)
                            <option
                                value="{{ $valeur }}"
                                {{ ($filterValues['departement'] ?? '') == $valeur ? 'selected' : '' }}
                            >{{ $libelle }}</option>
                        @endforeach
                    </select>

                @elseif($filter === 'campagne')
                    {{--
                        ⚠️ « selected » EST INDISPENSABLE, ET SON ABSENCE NE CASSE RIEN.

                        🐞 Constaté sur « Consulter les coopératives » : le critère
                        était bien posé — filterValues portait la délégation et la
                        liste était réellement filtrée — mais le menu affichait
                        « Toutes les délégations ». wire:model lie la valeur ; il
                        n'écrit PAS l'attribut « selected » dans le HTML rendu par
                        le serveur, et c'est ce HTML que l'utilisateur voit au
                        premier affichage comme à chaque re-rendu.

                        L'écran annonçait donc un périmètre et en montrait un autre,
                        sans la moindre erreur. C'est la pire forme de panne : celle
                        qu'on ne voit qu'en recomptant les lignes.

                        ⚠️ Comparaison LÂCHE (==) volontairement : les valeurs
                        reviennent en chaînes depuis Livewire, quand les clés d'options
                        peuvent être des entiers (delegations.id vaut « 1 » pour les
                        plus anciennes, un UUID pour les autres). Un === les
                        départagerait à tort.
                    --}}
                    <select
                        wire:model="filterValues.campagne"
                        class="block w-full px-3 py-2 text-gray-700 bg-white border rounded form-control"
                    >
                        @foreach($this->optionsCampagnes() as $valeur => $libelle)
                            <option
                                value="{{ $valeur }}"
                                {{ ($filterValues['campagne'] ?? '') == $valeur ? 'selected' : '' }}
                            >{{ $libelle }}</option>
                        @endforeach
                    </select>

                @elseif($filter === 'periode')
                    {{--
                        Les dates ne portent ni min ni max : c'est CampagnePeriode
                        qui recadre, côté serveur, seul endroit où une règle tienne.
                        Une borne hors campagne est ramenée dans la campagne, elle
                        ne vide pas la liste.
                    --}}
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block mb-1 text-xs text-gray-500">Du</label>
                            <input
                                type="date"
                                wire:model="filterValues.periode.du"
                                class="block w-full px-3 py-2 text-gray-700 bg-white border rounded form-control"
                            >
                        </div>
                        <div>
                            <label class="block mb-1 text-xs text-gray-500">Au</label>
                            <input
                                type="date"
                                wire:model="filterValues.periode.au"
                                class="block w-full px-3 py-2 text-gray-700 bg-white border rounded form-control"
                            >
                        </div>
                    </div>

                    {{--
                        ⚠️ « Activité », pas « création ». Les producteurs créés en
                        novembre et ceux qui ont VENDU en novembre sont deux
                        populations sans rapport, et c'est la seconde que cet écran
                        montre.
                    --}}
                    <p class="mt-1 text-xs text-gray-400">
                        Date de transaction du producteur, non date de création de sa fiche
                    </p>

                @else
                    <input
                        type="text"
                        wire:model="filterValues.{{ $filter }}"
                        placeholder="Entrez {{ strtolower($availableFilters[$filter]) }}"
                        class="block w-full px-3 py-2 text-gray-700 bg-white border rounded form-control"
                        @if($filter === 'telephone') onkeypress="return allowOnlyNumbersFarmer(event)" @endif
                    >
                    {{--
                        Rappel affiché à l'utilisateur : la recherche porte sur le DÉBUT
                        de la valeur. Sans cette phrase, chercher « BOUA » pour trouver
                        « YEBOUA » ne renvoie rien et passe pour une panne.
                    --}}
                    <p class="mt-1 text-xs text-gray-400">Recherche sur le début de la valeur</p>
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
    // Le champ téléphone n'accepte que des chiffres. Le nettoyage sérieux se fait
    // côté serveur (applyFilters) : ceci n'est qu'un confort de saisie.
    function allowOnlyNumbersFarmer(event) {
        const charCode = event.which ? event.which : event.keyCode;
        if (charCode > 31 && (charCode < 48 || charCode > 57)) {
            event.preventDefault();
            return false;
        }
        return true;
    }
</script>
@endpush
