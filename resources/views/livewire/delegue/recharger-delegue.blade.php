<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ __('Recharger un délégué') }}</span>
        </x-slot>

        <x-slot name="content">
            <div class="grid gap-4 sm:grid-cols-2 sm:gap-6">
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="lastname">
                        Nom
                    </label>
                    <input readonly
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('user.lastname') ? ' border-red-500' : '' }} rounded
                                 py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="user.lastname"
                        name="lastname" id="lastname" type="text" placeholder="Nom">
                    @error('user.lastname')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="firstname">
                        Prénoms
                    </label>
                    <input readonly
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('user.firstname') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="user.firstname"
                        name="firstname" id="firstname" type="text" placeholder="Prénoms">
                    @error('user.firstname')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="firstname">
                        Solde Actuel
                    </label>
                    <input readonly
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('solde') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="solde"
                        name="solde" id="solde" type="text" placeholder="Solde">
                    @error('solde')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="firstname">
                        Saisir le montant à recharger
                    </label>
                    {{-- 
                    <input
                        x-data="{ mask: Number, thousandsSeparator: ' ', signed: false,  max: 10000000 }"  
                        x-init="IMask($refs.amount, { mask, thousandsSeparator, signed,  max })"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('amount') ? ' border-red-500' : '' }} rounded py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" 
                        autocomplete="off"
                        wire:model.lazy="amount" 
                        x-ref="amount"
                        name="amount" 
                        id="solde" 
                        type="text"
                        maxlength="9"
                        placeholder="Montant"  
                        oninput="this.value = this.value.replace(/[^0-9]/g, '');"
                       
                    >
                    --}}
                    <input
                        x-data="{ mask: Number, thousandsSeparator: ' ', signed: false }"  
                        x-init="IMask($refs.amount, { mask, thousandsSeparator, signed })"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('amount') ? ' border-red-500' : '' }} rounded py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" 
                        autocomplete="off"
                        wire:model.lazy="amount" 
                        x-ref="amount"
                        name="amount" 
                        id="solde" 
                        type="text"
                        
                        placeholder="Montant"  
                        oninput="this.value = this.value.replace(/[^0-9]/g, '');"
                    >

                    @error('amount')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
            </div>

        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" wire:loading.attr="disabled" wire:click="save" wire:disabled="!$montantValide" type="button">
                    <span wire:loading wire:target="save" class="custom-loader"> Chargement en cours ...</span>
                    <span wire:loading.remove>{{ __('Valider') }}</span>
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

