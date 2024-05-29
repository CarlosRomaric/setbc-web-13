<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ __('Demande de rechargement') }}</span>
        </x-slot>

        <x-slot name="content">
            <div class="rechargement grid gap-4 sm:grid-cols-2 sm:gap-6">
                <div class="w-full px-3 mb-6 md:mb-0" >
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="amount">
                       Initiateur
                    </label>
                    @error('rechargement.autor')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0" >
                    <input readonly
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('rechargement.autor') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="rechargement.autor"  
                        type="text" placeholder="Initiateur" >
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="amount">
                    Montant du dépôt (FCFA)
                    </label>
                     @error('amount')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0" x-data="{ mask: Number, thousandsSeparator: ' ', signed: false, min: 1000, max: 100000000 }" x-init="IMask($refs.amount, { mask, thousandsSeparator, signed, min, max })">
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('amount') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="amount"
                        type="text" placeholder="Montant" x-ref="amount">
                </div>
                <div class="w-full px-3 mb-6 md:mb-0" >
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="fee">
                        Frais (FCFA)
                    </label>
                </div>
                <div class="w-full px-3 mb-6 md:mb-0" x-data="{ mask: Number, thousandsSeparator: ' ', signed: false, min: 0, max: 100000000 }" x-init="IMask($refs.fee, { mask, thousandsSeparator, signed, min, max })">
                    <input readonly 
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="fee" x-ref="fee"
                        type="text" placeholder="Frais" >
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="amount">
                    Montant hors Frais (FCFA) 
                    </label>
                    @error('rechargement.amount')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0" x-data="{ mask: Number, thousandsSeparator: ' ', signed: false, min: 1000, max: 100000000 }" x-init="IMask($refs.amount_without_fee, { mask, thousandsSeparator, signed, min, max })">
                    <input 
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('rechargement.amount') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="rechargement.amount"
                        type="text" placeholder="Montant du rechargement" x-ref="amount_without_fee">
                </div>
                <div class="w-full px-3 mb-6 md:mb-0" >
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="date">
                       Date de l'opération
                    </label>
                    @error('rechargement.date')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <input readonly
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('rechargement.date') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="rechargement.date" id="date"
                        type="text" placeholder="Date">
                </div>
                <div class="w-full px-3 mb-6 md:mb-0" >
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="title">
                        Libellé de l'opération
                    </label>
                </div>
                <div class="w-full px-3 mb-6 md:mb-0" >
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('rechargement.title') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="rechargement.title" id="title"
                        type="text" placeholder="Libellé de l'opération" >
                </div>
                <div class="w-full px-3 mb-6 md:mb-0" >
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="title">
                        Delegation Regionale
                    </label>
                </div>
                <div class="w-full px-3 mb-6 md:mb-0" >
                   <input wire:model.lazy="delegation" readonly class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" type="text" placeholder="entrer la delegation" id="">
                   </input>
                </div>
                <div class="w-full px-3 mb-6 md:mb-0" >
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="title">
                        Ville / Localité
                    </label>
                </div>
                <div class="w-full px-3 mb-6 md:mb-0" >
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border {{ $errors->has('rechargement.locality') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="rechargement.locality" id="title"
                        type="text" placeholder="Entrez la la ville / localité" >
                </div>

                <div class="w-full px-3 mb-6 md:mb-0" >
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="title">
                       Liste des Banques 
                      
                    </label>
                   
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                       
                    <select name="rechargement.bank" id="" wire:model="rechargement.bank" class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('rechargement.bank') ? ' border-red-500' : '' }}">
                        <option value=" ">Choississez la banque</option>
                        {{-- 
                        <option value="SGBCI">SGBCI</option>
                        <option value="BNI">BNI</option>
                        <option value="BACI">BACI</option>
                        --}}
                        
                            @foreach ($banks as $bank)
                                <option value="{{ $bank->name }}">{{ $bank->name }}</option>
                            @endforeach  
                       
                    </select>
                    
                    
                </div>
            </div>
            
            <div class="w-full px-3 mb-6 md:mb-0">
                <br>
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold my-3" for="pj">
                    Pièce jointe <small> (jpg, png ou pdf - 20 Mo maxi) </small>
                </label>
                
            </div>
            <div class="w-full px-3 mb-6 md:mb-0">
                <input accept="image/jpeg,image/png,application/pdf"
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('pj') ? ' border-red-500' : '' }} rounded
                            py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                    wire:model="pj"
                    type="file" >
                @error('pj')
                <p class="text-red-500 text-sm">{{ $message }}</p>
                @enderror
            </div>
                
        </x-slot>
		
        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" wire:loading.attr="disabled"  wire:click="save" type="button">
                    <span wire:loading wire:target="save" class="custom-loader"> Chargement en cours ...</span>
                    <span wire:loading.remove>{{ __('Envoyer la demande') }}</span>
                </button>
                <!-- <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto" >
                    <button class="btn-primary">
                        
                    </button>
                </span> -->
            </span>
            <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto">
                <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                {{ __('Annuler') }}
                </button>
            </span> 
        </x-slot>

    </x-custom-modal>
</div>