<div class="w-full">
<x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
    <x-slot name="title">
            <span class="px-3">{{ __('Ajouter une simbox') }}</span>
    </x-slot>
    <x-slot name="content">
        <div class="gird gap-4 sm:grid-cols-2 sm:gap-6">
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="reference">
                        Numéro
                    </label>
                    <input
                        class="del_mask appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('simbox.number_simbox') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="simbox.number_simbox"
                        name="number_simbox" x-data="{ mask: '00 00 00 00 00' }" x-init="IMask($refs.number_simbox, { mask })" x-ref="number_simbox" id="number_simbox" type="text" placeholder="Numéro">
                    @error('simbox.number_simbox')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
        </div>
      
    </x-slot>
        <x-slot name="buttons">
                <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                    <button class="btn-primary" wire:loading.attr="disabled" wire:click="save" type="button">
                    <span wire:loading wire:target="save" class="custom-loader"> Chargement en cours ...</span>
                        {{ __('Enregistrer') }}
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
