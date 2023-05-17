<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ __('Création d\'une coopérative') }}</span>
        </x-slot>

        <x-slot name="content">
            <div class="grid gap-4 sm:grid-cols-2 sm:gap-6">
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="type">
                        Délégation
                    </label>
                    @if(is_null($this->delegation))
                    <div class="relative">
                         <select
                            wire:model.lazy="delegation_id"
                            class="block appearance-none w-full bg-gray-200 border
                            text-gray-700 py-3 px-4 pr-8 rounded leading-tight focus:outline-none focus:bg-white
                             focus:border-gray-500 {{ $errors->has('delegation_id') ? ' border-red-500' : '' }}"
                            id="select" name="delegation_id">
                            <option value="">Sélectionner une délégation</option>
                            @foreach($delegations as $delegation)
                                <option value="{{ $delegation->id }}">{{ $delegation->delegation_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @else
                    <input
                            class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('delegation.delegation_name') ? ' border-red-500' : '' }} rounded
                                    py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"  type="text" readonly value="{{$delegation->delegation_name ?? ''}}">
                    @endif
                    @error('agribusiness.delegation_id')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="sigle">
                        Identifiant
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('agribusiness.reference') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="agribusiness.reference"
                        name="sireferencegle" id="reference" type="text" placeholder="Identifiant">
                    @error('agribusiness.reference')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="name">
                        Raison sociale
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('agribusiness.name') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="agribusiness.name"
                        name="name" id="name" type="text" placeholder="Raison sociale">
                    @error('agribusiness.name')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="sigle">
                        Sigle
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('agribusiness.sigle') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="agribusiness.sigle"
                        name="sigle" id="sigle" type="text" placeholder="Sigle" >
                    @error('agribusiness.sigle')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="address">
                        Email
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('agribusiness.email') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="agribusiness.email"
                        name="email" id="email" type="email" placeholder="Email">
                    @error('agribusiness.email')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="address">
                        Adresse
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('agribusiness.address') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="agribusiness.address"
                        name="address" id="address" type="text" placeholder="Adresse">
                    @error('agribusiness.address')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="address">
                        Département
                    </label>
                         <select
                            wire:model.lazy="agribusiness.departement"
                            class="block appearance-none w-full bg-gray-200 border
                            text-gray-700 py-3 px-4 pr-8 rounded leading-tight focus:outline-none focus:bg-white
                             focus:border-gray-500 {{ $errors->has('agribusiness.departement') ? ' border-red-500' : '' }}"
                            id="departement" name="departement">
                            <option value="">Sélectionner un département</option>
                            @foreach($departements as $departement)
                                <option>{{ $departement->name }}</option>
                            @endforeach
                        </select>
                    @error('agribusiness.departement')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="city">
                        Ville
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('agribusiness.city') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="agribusiness.city"
                        name="city" id="city" type="text" placeholder="Ville">
                    @error('agribusiness.city')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div x-data="{ mask: '0000000000' }" x-init="IMask($refs.phone, { mask })" class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="phone">
                        Contact
                    </label>
                    <input
                        class="ci_mask appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('agribusiness.phone') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="agribusiness.phone"
                        name="phone" x-ref="phone" type="text" min="0" placeholder="Contact">
                    @error('agribusiness.phone')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="manager">
                        Point focal
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('agribusiness.manager') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="agribusiness.manager"
                        name="manager" id="manager" type="text" placeholder="Point focal">
                    @error('agribusiness.manager')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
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
        $('#select2').select2();
    });
</script>