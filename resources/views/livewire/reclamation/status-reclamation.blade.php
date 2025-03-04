
<div class ="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700 uppercase text-center font-semibold"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:flex flex-row-reverse"
    >
    <x-slot name="title">
        <span class="px-3 align-middle">
            <h1 class="font-semibold"> Statut de la reclamation {{ $reclamation->reference }}</h1>
        </span>
    </x-slot>

    <x-slot name="content">
        <div class="w-full px-3 mb-6 md:mb-0">
            <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="email">
                Statut
            </label>
           <select name="status" id="" wire:model="status" class="appearance
           -none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('status') ? ' border-red-500' : '' }} rounded
                    py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off">
                <option value="">Selectionnez un statut</option>
                <option value="En attente">En attente</option>
                <option value="Traité">Traité</option> 
           </select>
            @error('status')
                <p class="text-red-500 text-sm">{{ $message }}</p>
            @enderror
        </div>
        <div class="w-full px-3 mb-6 my-4 md:mb-0">
            <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="email">
                Commentaire
            </label>
            <textarea name="" id="" class="appearance
           -none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('comment') ? ' border-red-500' : '' }} rounded
                    py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off" wire:model="comment" placeholder="Donnez nous une brêve explication de la résolution de la réclamation"></textarea>
            @error('comment')
                <p class="text-red-500 text-sm">{{ $message }}</p>
            @enderror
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
                <button class="btn-primary bg-green-500"  wire:loading.attr="disabled" wire:click="changeStatus"   type="button">
                        <span wire:loading wire:target="exportSelected" class="custom-loader"> Chargement en cours ...</span>
                        <span wire:loading.remove>{{ __('Valider') }}</span>
                    </button>  
                   
                    
                </span>
           
            
       </div>
       
    </x-slot>

    </x-custom-modal>
</div>








