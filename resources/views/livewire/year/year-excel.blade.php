
<div class ="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700 uppercase text-center font-semibold"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:flex flex-row-reverse"
    >
    <x-slot name="title">
        <span class="px-3 align-middle">
            <h1 class="font-semibold"> Exporter la liste des campagnes</h1>
        </span>
    </x-slot>

    <x-slot name="content">
        <div class="w-full px-3 mb-6 md:mb-0">
            <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="email">
                Email
            </label>
            <input
                class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('email') ? ' border-red-500' : '' }} rounded
                        py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                wire:model.lazy="email"
                name="lastname" id="email" type="email" placeholder="Entrez votre email">
            @if($emailError)
                <p class="text-red-500 text-sm">{{ $emailError }}</p>
            @endif
        </div>

        <!-- Date Range Selection -->
        <div class="w-full px-3 mb-6 md:mb-0 mt-4">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="startDate">
                        Date de début
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('startDate') ? ' border-red-500' : '' }} rounded
                                py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white"
                        wire:model.lazy="startDate"
                        id="startDate" type="date">
                    @if($dateError)
                        <p class="text-red-500 text-sm">{{ $dateError }}</p>
                    @endif
                </div>

                <div>
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="endDate">
                        Date de fin
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('endDate') ? ' border-red-500' : '' }} rounded
                                py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white"
                        wire:model.lazy="endDate"
                        id="endDate" type="date">
                </div>
            </div>
        </div>
    </x-slot>
    <x-slot name="buttons">
       <div class="flex justify-between mt-4">
           
                
                <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto">
                    <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                    {{ __('Annuler') }}
                    </button>
                </span>
                <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary bg-green-500"  wire:loading.attr="disabled" wire:click="exportSelected"  type="button">
                        <span wire:loading wire:target="exportSelected" class="custom-loader"> Chargement en cours ...</span>
                        <span wire:loading.remove>{{ __('Valider') }}</span>
                    </button>  
                   
                    
                </span>
           
            
       </div>
       
    </x-slot>

    </x-custom-modal>
</div>








