<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span>{{ __('Modification de l\'acheteur') }}</span>
        </x-slot>

        <x-slot name="content">
            <div class="grid gap-4 sm:grid-cols-2 sm:gap-6">
 				<div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="type">
                        Délégation
                    </label>
                    <div class="relative">
                         <select
                            wire:model.lazy="buyer.delegation_id"
                            class="block appearance-none w-full bg-gray-200 border
                            text-gray-700 py-3 px-4 pr-8 rounded leading-tight focus:outline-none focus:bg-white
                             focus:border-gray-500 {{ $errors->has('buyer.delegation_id') ? ' border-red-500' : '' }}"
                            id="select" name="buyer.delegation_id">
                            <option value="">Sélectionner une délégation</option>
                            @foreach($delegations as $delegation)
                                <option value="{{ $delegation->id }}">{{ $delegation->delegation_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @error('buyer.delegation_id')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="type">
                        Type d'acheteur
                    </label>
                    <div class="relative">
                        <select
                            wire:model.lazy="type"
                            class="block appearance-none w-full bg-gray-200 border
                            text-gray-700 py-3 px-4 pr-8 rounded leading-tight focus:outline-none focus:bg-white
                             focus:border-gray-500 {{ $errors->has('type') ? ' border-red-500' : '' }}" name="type"
                            id="type">
                            <option value="">Sélectionner le type d'acheteur</option>
                            <option value="PARTICULIER">PARTICULIER</option>
                            <option value="ENTREPRISE">ENTREPRISE</option>
                        </select>
                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-gray-700">
                            <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                <path d="M9.293 12.95l.707.707L15.657 8l-1.414-1.414L10 10.828 5.757 6.586 4.343 8z"/>
                            </svg>
                        </div>
                    </div>
                    @error('type')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                @if ($isBusiness)
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="name">
                            Raison sociale
                        </label>
                        <input
                            class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('buyer.name') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                            wire:model.lazy="buyer.name"
                            name="name" id="name" type="text" placeholder="Raison sociale">
                        @error('buyer.name')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="commercial_register">
                            Registre de commerce
                        </label>
                        <input
                            class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('buyer.commercial_register') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                            wire:model.lazy="buyer.commercial_register"
                            name="commercial_register" id="commercial_register" type="text" placeholder="Registre de commerce">
                        @error('buyer.commercial_register')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                        @enderror
                    </div>
                @endif
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="created_year">
                        Année de début d'activités
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('buyer.created_year') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="buyer.created_year"
                        name="created_year" id="created_year" type="number" placeholder="Année de début d'activités" readonly>
                    @error('buyer.created_year')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="col-span-2">
                    Interlocuteur
                    <hr>
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="lastname">
                        Nom
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('buyer.lastname') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="buyer.lastname"
                        name="lastname" id="lastname" type="text" placeholder="Nom">
                    @error('buyer.lastname')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="firstname">
                        Prénoms
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('buyer.firstname') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="buyer.firstname"
                        name="firstname" id="firstname" type="text" placeholder="Prénoms">
                    @error('buyer.firstname')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div x-data="{ mask: '0000000000' }" x-init="IMask($refs.phone, { mask })" class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="phone">
                        Contact
                    </label>
                    <input
                        class="ci_mask appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('buyer.phone') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="buyer.phone"
                        name="phone" x-ref="phone" type="text" min="0" placeholder="Contact">
                    @error('buyer.phone')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="email">
                        Email
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('buyer.email') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="buyer.email"
                        name="email" id="email" type="email" placeholder="Email">
                    @error('buyer.email')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="address">
                        Département
                    </label>
                         <select
                            wire:model.lazy="buyer.departement"
                            class="block appearance-none w-full bg-gray-200 border
                            text-gray-700 py-3 px-4 pr-8 rounded leading-tight focus:outline-none focus:bg-white
                             focus:border-gray-500 {{ $errors->has('buyer.departement') ? ' border-red-500' : '' }}"
                            id="departement" name="departement">
                            <option value="">Sélectionner un département</option>
                            @foreach($departements as $departement)
                                <option>{{ $departement->name }}</option>
                            @endforeach
                        </select>
                    @error('buyer.departement')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="address">
                        Adresse
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('buyer.address') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="buyer.address"
                        name="address" id="address" type="text" placeholder="Adresse">
                    @error('buyer.address')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" wire:click="update" type="button">
                    {{ __('Valider') }}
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
