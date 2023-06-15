<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary pr-60"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title" >
            <div class="py-5 pl-48 font-bold text-red-500 text-center">
            <!-- <i class="fa fa-trash text-red-500 py-5"></i>  -->
            {{ __('Suppression de chargement') }}
            </div>
        </x-slot>

        <x-slot name="content">
             
            <div class="grid">
                <div class="w-full font-bold text-xl px-3 text-center mb-6 md:mb-0">
                    <i class="fa fa-exclamation-triangle text-red-500 fa-3x py-5"></i>
                    <br/>
                    Voulez vous supprimer cet chargement ?
                    
                </div>
            </div>
                
        </x-slot>
    
        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" wire:click="destroy" type="button">
                    
                    <span wire:loading wire:target="destroy" class="custom-loader"> Chargement en cours ...</span>
                    <span wire:loading.remove>  {{ __('Oui') }}</span>
                   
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