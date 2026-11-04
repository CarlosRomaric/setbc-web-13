
<div class ="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700 uppercase text-center font-semibold"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:flex flex-row-reverse"
    >
    <x-slot name="title">
        <span class="px-3 align-middle">
            <h1 class="font-semibold"> Export de la liste de l'historique de rechargements</h1>
        </span>
    </x-slot>

    <x-slot name="content">
        <div class="w-full px-3 mb-6 md:mb-0">
            <label class="block mb-2 text-xs font-bold tracking-wide text-gray-700 uppercase" for="email">
                Email
            </label>
            <input
                class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('email') ? ' border-red-500' : '' }} rounded
                        py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                wire:model.lazy="email"
                name="email" id="email" type="email" placeholder="Entrez votre email">
            @error('email')
                <p class="text-sm text-red-500">{{ $message }}</p>
            @enderror
            {{-- ⚠️ L'erreur posée par exportSelected() (Concerns\ValidatesExportEmail)
                 vit dans $emailError, pas dans le sac d'erreurs : @error ne l'affiche
                 pas. Sans cette ligne, l'utilisateur ne voyait que l'alerte
                 SweetAlert — rien du tout quand le CDN est bloqué. --}}
            @if($emailError)
                <p class="text-sm text-red-500">{{ $emailError }}</p>
            @endif
        </div>

        <div class="w-full px-3 mt-4 mb-6 md:mb-0">
            <label class="block mb-2 text-xs font-bold tracking-wide text-gray-700 uppercase" for="startDate">
                Date de début
            </label>
            <input
                class="block w-full px-4 py-3 mb-1 leading-tight text-gray-700 bg-gray-100 border rounded appearance-none focus:outline-none focus:bg-white" autocomplete="off"
                wire:model.lazy="startDate"
                name="startDate" id="startDate" type="date" placeholder="Sélectionnez la date de début">
        </div>

        <div class="w-full px-3 mb-6 md:mb-0">
            <label class="block mb-2 text-xs font-bold tracking-wide text-gray-700 uppercase" for="endDate">
                Date de fin
            </label>
            <input
                class="block w-full px-4 py-3 mb-1 leading-tight text-gray-700 bg-gray-100 border rounded appearance-none focus:outline-none focus:bg-white" autocomplete="off"
                wire:model.lazy="endDate"
                name="endDate" id="endDate" type="date" placeholder="Sélectionnez la date de fin">
        </div>

        @if($dateError)
            <div class="w-full px-3 mb-6 md:mb-0">
                <p class="text-sm text-red-500">{{ $dateError }}</p>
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








