<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title" >
            <span class="pr-40">{{ __('Transfert de chargement') }}</span>
        </x-slot>

        <x-slot name="content">
             
            <div class="grid">
                <div class="w-full px-3 text-center mb-6 md:mb-0">
                   
                      
                    Voulez vous transferer votre chargement pour le connaissement ?
                    
                </div>
            </div>
                
        </x-slot>
    
        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" wire:click="$emit('closeModal')" type="button">
                   
                    {{ __('Oui') }}
                   
                </button>
            </span>
            <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto">
                <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                {{ __('Non') }}
                </button>
            </span>
        </x-slot>

    </x-custom-modal>
</div>