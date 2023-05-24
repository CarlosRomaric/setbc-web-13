<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span>{{ __('Modification du rôle') }}</span>
        </x-slot>

        <x-slot name="content">
            <div class="grid gap-4 sm:grid-cols-1 sm:gap-6">
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="name">
                        Entrez le nom du rôle
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('role.name') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="role.name"
                        name="name" id="name" type="text" placeholder="Entrez le nom du rôle">
                    @error('role.name')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" wire:loading.attr="disabled" :disabled="loading" wire:click="update" type="button">
                    <span wire:loading wire:target="update" class="custom-loader"> Chargement en cours ...</span>
                    <span wire:loading.remove> {{ __('Valider') }}</span>
                    
                </button>
            </span>
            <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto">
                <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                {{ __('Annuler') }}
                </button>
            </span>
        </x-slot>

    </x-custom-modal>
</div>
