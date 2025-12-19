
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
                <strong>Information :</strong> Veuillez renseigner votre adresse e-mail ainsi que la date de début de l'extraction. Vous recevrez par e-mail les données correspondant à une période d'une semaine à partir de la date sélectionnée.
            </div>
        </div>

        <div class="w-full px-3 mb-6 md:mb-0">
            <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="email">
                Email
            </label>
            <input
                class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('email') ? ' border-red-500' : '' }} rounded
                        py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                wire:model.lazy="email"
                name="lastname" id="email" type="email" placeholder="Entrez votre email">
            @error('email')
                <p class="text-red-500 text-sm">{{ $message }}</p>
            @enderror
        </div>

        <div class="w-full px-3 mb-6 md:mb-0">
            <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="startDate">
                Date de début
            </label>
            <input
                class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('startDate') ? ' border-red-500' : '' }} rounded
                        py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                wire:model.lazy="startDate"
                name="startDate" id="startDate" type="date">
            @error('startDate')
                <p class="text-red-500 text-sm">{{ $message }}</p>
            @enderror
        </div>

        <div class="w-full px-3 mb-6 md:mb-0">
            <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="endDate">
                Date de fin
            </label>
            <input
                class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('endDate') ? ' border-red-500' : '' }} rounded
                        py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                wire:model.lazy="endDate"
                name="endDate" id="endDate" type="date"
                readonly>
            @error('endDate')
                <p class="text-red-500 text-sm">{{ $message }}</p>
            @enderror
        </div>

        @if($dateError)
        <div class="w-full px-3 mb-6 md:mb-0">
            <p class="text-red-500 text-sm">{{ $dateError }}</p>
        </div>
        @endif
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








