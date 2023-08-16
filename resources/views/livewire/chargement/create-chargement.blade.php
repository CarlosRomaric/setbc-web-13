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
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="adg">
                        Quantité à charger (KG)
                    </label>
                        <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="chargement.quantity"  type="number" step="0.1" min="0.1"
                        placeholder="">
                        <!-- <input
                        type="text"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="chargement.quantity"
                        x-ref="quantity" 
                        placeholder=""> -->
                    @error('chargement.quantity')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>    
                

                <!-- <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="adg">
                        Spéculation
                    </label>
                    <select id="speculation" wire:model.lazy="speculation" wire:change="toggleStores"  style="width:250px;margin-top:10px" class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white">
                    <option value="">Sélectionnez une spéculation</option>
                        @foreach(App\Models\Speculation::All() as $speculation)
                            <option value="{{ $speculation->id }}" {{session()->get('speculation_id')==$speculation->id ? 'selected' : ''}} >{{ $speculation->speculation_name }}</option>
                        @endforeach
                    </select>
                </div> -->

                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="adg">
                        Spéculation
                    </label>
                    <select id="speculation" wire:model.lazy="speculation" wire:change="toggleStores"  style="width:280px;margin-top:10px" class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white">
                    <option value="">Sélectionnez une spéculation</option>
                        @foreach(App\Models\Speculation::All() as $speculation)
                            <option value="{{ $speculation->id }}" {{session()->get('speculation_id')==$speculation->id ? 'selected' : ''}} >{{ $speculation->speculation_name }}</option>
                        @endforeach
                    </select>
                    @error('speculation')
                        <p class="w-full flex text-red-500 text-sm">Veuillez sélectionner une speculation</p>
                    @enderror
                </div>
                
                @if($quantityToLoad && !empty($speculation))
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="adg">
                        Type de produit
                    </label>
                    <select id="type_produit" wire:model.lazy="type_produit" wire:change="toggleTypeProduct"   style="width:280px;margin-top:10px" class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white">
                    <option value="">Sélectionner le type de produit</option>
                       
                            <option value="Certifié">Certifié</option>
                            <option value="Ordinaire">Ordinaire</option>
                       
                    </select>
                    @error('type_produit')
                        <p class="w-full flex text-red-500 text-sm">Veuillez sélectionner le type de produit</p>
                    @enderror
                </div>
                
               
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="adg">
                        Quantité à charger (KG)
                    </label>
                        <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="chargement.quantity"  type="number" step="0.1" min="0.1"
                        placeholder="">
                        <!-- <input
                        type="text"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="chargement.quantity"
                        x-ref="quantity" 
                        placeholder=""> -->
                    @error('chargement.quantity')
                    <p class="text-red-500 text-sm">Le champ quantité à charger est obligatoire</p>
                    @enderror
                </div>   
                
                {{-- @if($type_produit === 'Certifié' || $type_produit ==='Ordinaire') --}}
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="adg">
                            Certification
                        </label>
                        <select id="certification" wire:model.lazy="certification"   style="width:280px;margin-top:10px" class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white select2" @if (isset($disableCertification) && $disableCertification == true) disabled @endif>
                        <option value="">Sélectionnez une certification</option>
                            @foreach($certificationData as $certification)
                                <option value="{{ $certification->id }}" >{{ $certification->name }}</option>
                            @endforeach
                        </select>
                        @error('certification')
                            <p class="w-full flex text-red-500 text-sm">Veuillez sélectionner une certification</p>
                        @enderror
                    </div>
                   
                {{-- @endif --}}
                @endif

                <div class="flex gray-400">
                    <div class="w-full px-3 mb-6 md:mb-0">
                       @if($showStores && !empty($speculation))
                        <p class="text-red-500">
                            Selectionnez un magasin pour enregistré votre chargement
                        </p>
                       
                            @foreach($storages as $storage)
                              
                                <label class="custom-radio-label flex my-4">
                                    <div style="box-shadow:none" class="bg-white-300 shadow border-blue-700 w-6 h-6 p-1 flex justify-center items-center mr-2">
                                        <input name="storage_id" type="radio" wire:model.lazy="storage_id" value="{{ $storage['id'] }}">
                                    </div>
                                    <span class="select-none">{{ $storage['name'] }} Stock : {{ $storage['stock'] }} <small>Kg</small></span><br>
                                </label>
                            @endforeach
                       @endif
                    </div>
                </div>
                @error('storage_id')
                <p class="text-red-500 text-sm">Veuillez sélectionner des magasins pour cet chargement</p>
                @enderror
            </div>
        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" wire:loading.attr="disabled" wire:click="save" type="button">
                    <span wire:loading wire:target="save" class="custom-loader"> Chargement en cours ...</span>
                    <span wire:loading.remove> {{ __('Enregistrer') }}</span>
                   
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
       
<!-- <script>
    $(document).ready(function() {
    	$('.select2').select2();
	});
</script> -->