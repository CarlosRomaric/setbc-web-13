
<div class ="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700 uppercase text-center font-semibold"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:flex flex-row-reverse"
    >
    <x-slot name="title">
        <span class="px-3 align-middle">
            <h1 class="font-semibold"> Historique des achats</h1>
        </span>
    </x-slot>

    <x-slot name="content">
        <div class="w-full px-3 mb-4">
            <div class="p-3 text-sm text-blue-800 rounded-lg bg-blue-50">
                <strong>Information :</strong> Renseignez votre adresse e-mail et la période souhaitée.
                Le fichier vous sera envoyé par e-mail une fois prêt, et reprendra exactement ce que
                l’écran affiche : coopérative, type d’achat, recherche et filtres en cours.
            </div>
        </div>

        <div class="w-full px-3 mb-6 md:mb-0">
            <label class="block mb-2 text-xs font-bold tracking-wide text-gray-700 uppercase" for="email">
                Email
            </label>
            <input
                class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('email') || !empty($emailError) ? ' border-red-500' : '' }} rounded
                        py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                wire:model.lazy="email"
                name="lastname" id="email" type="email" placeholder="Entrez votre email">
            @error('email')
                <p class="text-sm text-red-500">{{ $message }}</p>
            @enderror
            @if(!empty($emailError))
                <p class="text-sm text-red-500">{{ $emailError }}</p>
            @endif
        </div>

        <div class="w-full px-3 mb-6 md:mb-0">
            <label class="block mb-2 text-xs font-bold tracking-wide text-gray-700 uppercase" for="startDate">
                Date de début <span class="text-red-500">*</span>
            </label>
            <input
                class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ !empty($dateError) ? ' border-red-500' : '' }} rounded py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white"
                wire:model.lazy="startDate"
                type="date"
                id="startDate"
                required>
        </div>

        <div class="w-full px-3 mb-6 md:mb-0">
            <label class="block mb-2 text-xs font-bold tracking-wide text-gray-700 uppercase" for="endDate">
                Date de fin <span class="text-red-500">*</span>
            </label>
            {{-- ⚠️ Ce champ était en « readonly » : la date de fin était imposée à
                 sept jours après le début, ce qui obligeait à répéter l'extraction
                 des dizaines de fois pour couvrir une campagne. La protection ne
                 tient plus au nombre de jours mais au NOMBRE DE LIGNES, compté
                 ci-dessous avant l'envoi. --}}
            <input
                class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ !empty($dateError) ? ' border-red-500' : '' }} rounded py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white"
                wire:model.lazy="endDate"
                type="date"
                id="endDate"
                required>
            @if(!empty($dateError))
                <p class="text-sm text-red-500">{{ $dateError }}</p>
            @endif
        </div>

        {{-- Le volume demandé, annoncé AVANT de valider : l'utilisateur sait ce
             qu'il déclenche, et pourquoi c'est refusé le cas échéant. --}}
        @if(!is_null($lignesEstimees))
            <div class="w-full px-3 mt-3">
                @if($lignesEstimees === 0)
                    <div class="p-3 text-sm text-yellow-800 rounded-lg bg-yellow-50">
                        Aucun achat sur cette période.
                    </div>
                @elseif($lignesEstimees > $this->plafond)
                    <div class="p-3 text-sm text-red-800 rounded-lg bg-red-50">
                        <strong>{{ number_format($lignesEstimees, 0, ',', ' ') }} achats</strong> sur cette période,
                        au-delà du maximum de {{ number_format($this->plafond, 0, ',', ' ') }}.
                        Réduisez la période, ou choisissez une coopérative.
                    </div>
                @else
                    <div class="p-3 text-sm text-green-800 rounded-lg bg-green-50">
                        <strong>{{ number_format($lignesEstimees, 0, ',', ' ') }} achats</strong> seront extraits.
                    </div>
                @endif
            </div>
        @endif
    </x-slot>
    <x-slot name="buttons">
       <div class="flex justify-between mt-4">


                <span class="flex w-full mt-3 rounded-md shadow-sm sm:mt-0 sm:w-auto">
                    <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                    {{ __('Annuler') }}
                    </button>
                </span>
                <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="bg-green-500 btn-primary"  wire:loading.attr="disabled" wire:click="exportSelected"  type="button">
                        <span wire:loading wire:target="exportSelected" class="custom-loader"> Chargement en cours ...</span>
                        <span wire:loading.remove>{{ __('Valider') }}</span>
                    </button>


                </span>


       </div>

    </x-slot>

    </x-custom-modal>
</div>








