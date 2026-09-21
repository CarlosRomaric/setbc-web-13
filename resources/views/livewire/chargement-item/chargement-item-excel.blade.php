
<div class ="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700 uppercase text-center font-semibold"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:flex flex-row-reverse"
    >
    <x-slot name="title">
        <span class="px-3 align-middle">
            <h1 class="font-semibold"> Exporter la liste des éléments de chargement</h1>
        </span>
    </x-slot>

    <x-slot name="content">
        <div class="w-full px-3 mb-4">
            <div class="p-3 text-sm text-blue-800 rounded-lg bg-blue-50">
                <strong>Information :</strong> Renseignez votre adresse e-mail : le fichier vous y sera envoyé une fois prêt.
                Les dates sont <strong>facultatives</strong> — laissez-les vides pour exporter <strong>tout le chargement</strong>,
                ou renseignez-les toutes les deux pour n'extraire qu'une période.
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
                Date de début <span class="text-xs font-normal normal-case text-gray-500">(facultative)</span>
            </label>
            <input
                class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ !empty($dateError) ? ' border-red-500' : '' }} rounded py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white"
                wire:model.lazy="startDate"
                type="date"
                id="startDate">
        </div>

        <div class="w-full px-3 mb-6 md:mb-0">
            <label class="block mb-2 text-xs font-bold tracking-wide text-gray-700 uppercase" for="endDate">
                Date de fin <span class="text-xs font-normal normal-case text-gray-500">(facultative)</span>
            </label>
            <input
                class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ !empty($dateError) ? ' border-red-500' : '' }} rounded py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white"
                wire:model.lazy="endDate"
                type="date"
                id="endDate">
            @if(!empty($dateError))
                <p class="text-sm text-red-500">{{ $dateError }}</p>
            @endif
        </div>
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
