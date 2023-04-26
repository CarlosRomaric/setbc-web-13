<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ __('Création de chargement') }}</span>
        </x-slot>

        <x-slot name="content">
            <div class="grid gap-4 sm:grid-cols-2 sm:gap-6">
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="adg">
                        ADG
                    </label>
                    <input readonly
                        class="appearance-none block w-full bg-gray-100 text-gray-700 rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="fullname"
                        type="text" placeholder="">
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="adg">
                        Date
                    </label>
                    <input readonly
                        class="appearance-none block w-full bg-gray-100 text-gray-700 rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="date"
                        type="text" placeholder="">
                </div>
                {{--
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="adg">
                        Quantité à charger (KG)
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="chargement.quantity" type="number" step="0.1" min="0.1"
                        placeholder="">
                    @error('chargement.quantity')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>    
                --}}
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="adg">
                        Spéculation
                    </label>
                    <select id="speculation" wire:model.lazy="speculation" style="width:250px;margin-top:10px" class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white">
                        <option value="">Sélectionnez une spéculation</option>
                        @foreach(App\Models\Speculation::All() as $speculation)
                            <option value="{{ $speculation->id }}" {{session()->get('speculation_id')==$speculation->id ? 'selected' : ''}} >{{ $speculation->speculation_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex gray-400">
                    <div class="w-full px-3 mb-6 md:mb-0">
                        @foreach($storages as $storage)
                            <label class="custom-checkbox-label flex my-4">
                                <div class="bg-gray-300 shadow border-blue-700 w-6 h-6 p-1 flex justify-center items-center mr-2">
                                    <input type="checkbox" wire:model.lazy="storage_id" value="{{ $storage['id'] }}" class="hidden">
                                    <svg class="hidden w-4 h-4 text-blue-800 pointer-events-none" viewBox="0 0 172 172">
                                        <g fill="none"
                                        stroke-width="none"
                                        stroke-miterlimit="10"
                                        font-family="none"
                                        font-weight="none"
                                        font-size="none"
                                        text-anchor="none"
                                        style="mix-blend-mode:normal">
                                            <path d="M0 172V0h172v172z"/>
                                            <path d="M145.433 37.933L64.5 118.8658 33.7337 88.0996l-10.134 10.1341L64.5 139.1341l91.067-91.067z" fill="currentColor" stroke-width="2"/>
                                        </g>
                                    </svg>
                                </div>
                                <span class="select-none">{{ $storage['name'] }} Stock : {{ $storage['stock'] }} <small>Kg</small></span><br>
                            </label>
                        @endforeach
                    </div>
                </div>
                @error('storage_id')
                <p class="text-red-500 text-sm">Veuillez sélectionner des magasins pour cet chargement</p>
                @enderror
            </div>
        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" wire:click="save" type="button">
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
       
<script>
    $(document).ready(function() {
    	$('.select2').select2();
	});
</script>