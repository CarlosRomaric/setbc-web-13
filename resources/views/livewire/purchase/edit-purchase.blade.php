<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ __('Modification d\'une campagne') }}</span>
        </x-slot>

        <x-slot name="content">
            <div class="grid gap-4 sm:grid-cols-2 sm:gap-6">
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="lastname">
                        Nom
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('farmer.lastname') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="farmer.lastname"
                        type="text" placeholder="Nom">
                    @error('farmer.lastname')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="firstname">
                        Prénoms
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('farmer.firstname') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="farmer.firstname"
                        name="firstname" id="firstname" type="text" placeholder="Prénoms">
                    @error('farmer.firstname')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="gender">
                        Sexe
                    </label>
                    <div class="relative">
                        <select
                            wire:model.lazy="farmer.gender"
                            class="block appearance-none w-full bg-gray-200 border
                            text-gray-700 py-3 px-4 pr-8 rounded leading-tight focus:outline-none focus:bg-white
                             focus:border-gray-500 {{ $errors->has('farmer.gender') ? ' border-red-500' : '' }}"
                            id="gender">
                            <option value="">Sélectionner le sexe</option>
                            <option value="M">Masculin</option>
                            <option value="F">Feminin</option>
                        </select>
                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-gray-700">
                            <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path d="M9.293 12.95l.707.707L15.657 8l-1.414-1.414L10 10.828 5.757 6.586 4.343 8z"/></svg>
                        </div>
                    </div>
                    @error('farmer.gender')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="phone">
                        Contact
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('farmer.phone') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="farmer.phone"
                        name="phone" id="phone" type="text" placeholder="Contact">
                    @error('farmer.phone')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="birthday">
                        Date de naissance
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('farmer.birthday') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="farmer.birthday"
                        name="birthday" id="birthday" type="date" placeholder="Date de naissance">
                    @error('farmer.birthday')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="birth_place">
                        Lieu de naissance
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('farmer.birth_place') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="farmer.birth_place"
                        name="birth_place" id="birth_place" type="text" placeholder="Lieu de naissance">
                    @error('farmer.birth_place')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="residence">
                        Résidence
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('farmer.residence') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="farmer.residence"
                        name="residence" id="residence" type="text" placeholder="Résidence">
                    @error('farmer.residence')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="delegation">
                        Délégation
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('farmer.delegation') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="farmer.delegation"
                        name="delegation" id="delegation" type="text" placeholder="Délégation">
                    @error('farmer.delegation')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" wire:loading.attr="disabled"  wire:click="update" type="button">
                   
                    <span wire:loading wire:target="save" class="custom-loader"> Chargement en cours ...</span>
                    <span wire:loading.remove>  {{ __('Valider') }}</span>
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
