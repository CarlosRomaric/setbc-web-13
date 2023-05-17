<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ __('Ajouter un chargement') }}</span>
        </x-slot>

        <x-slot name="content">
            <div class="grid gap-4 sm:grid-cols-2 sm:gap-6">
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="adg">
                        Quantité  charger (KG)
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="chargement_item.weight" type="number" step="0.1" min="0.1"
                        placeholder="">
                    @error('chargement_item.weight')
                        <p class="text-red-500 text-sm">Veuillez saisir la quantité chargée</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="adg">
                        Magasin
                    </label>
                    <select id="storage_id" wire:model.lazy="chargement_item.storage_id" style="width:250px;margin-top:10px" class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white">
                        <option value="">Sélectionnez une spéculation</option>
                        @foreach($storages as $storage)
                            <option value="{{ $storage['id'] }}" > {{ $storage['name'] }} Stock : {{ $storage['stock'] }} Kg</option>
                        @endforeach
                    </select>
                    @error('chargement_item.storage_id')
                        <p class="text-red-500 text-sm">Veuillez sélectionner un magasin</p>
                    @enderror
                </div>
            </div>
        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" wire:loading.attr="disabled" wire:click="save" type="button">
                    <span wire:loading wire:target="save" class="custom-loader"> Chargement en cours ...</span>
                    <span wire:loading.remove>  {{ __('Enregistrer') }}</span> 
                    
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
       
<script>
    $(document).ready(function() {
    	$('.select2').select2();
	});
</script>