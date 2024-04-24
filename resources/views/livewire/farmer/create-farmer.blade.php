<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ __('Création d\'un producteur') }}</span>
        </x-slot>

        <x-slot name="content">
            <div class="grid gap-4 sm:grid-cols-2 sm:gap-6">
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="picture">
                        Joindre une photo
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('picture') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white"
                        autocomplete="off"
                        wire:model="picture" type="file" >
                    <div wire:loading wire:target="picture">Chargement de la photo en cours...</div>
                    @error('picture')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    @if ($picture)
                        <img class="w-20 h-24" src="{{ $picture->temporaryUrl() }}" alt="img">
                    @endif
                </div>
                @if (auth()->user()->type == "CONSEIL")
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="agribusiness_id">
                        Coopérative
                    </label>
                    <div class="relative">
                        <select
                            wire:model.lazy="agribusiness_id"
                            class="block appearance-none w-full bg-gray-200 border select2
                            text-gray-700 py-3 px-4 pr-8 rounded leading-tight focus:outline-none focus:bg-white
                             focus:border-gray-500 {{ $errors->has('agribusiness_id') ? ' border-red-500' : '' }}"
                            id="gender">
                            <option value="">Sélectionner la coopérative</option>
                            @foreach($agribusinesses as $agribusiness)
                                <option value="{{ $agribusiness->id }}">{{ $agribusiness->sigle }}: {{ $agribusiness->name }}</option>
                            @endforeach
                        </select>
                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-gray-700">
                            <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path d="M9.293 12.95l.707.707L15.657 8l-1.414-1.414L10 10.828 5.757 6.586 4.343 8z"/></svg>
                        </div>
                    </div>
                    @error('agribusiness_id')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                @endif
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="identifier">
                        Matricule
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('farmer.identifier') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="farmer.identifier"
                        type="text" placeholder="Matricule">
                    @error('farmer.identifier')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="civility">
                        Civilité
                    </label>
                    <select
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('farmer.civility') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white"
                        wire:model.lazy="farmer.civility"
                        name="civility" id="civility">
                        <option value="">Civilité</option>
                        <option value="M">Madame</option>
                        <option value="Mme">Mademoiselle</option>
                        <option value="M">Monsieur</option>
                    </select>
                    @error('farmer.civility')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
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
                <div x-data="{ mask: '0000000000' }" x-init="IMask($refs.phone, { mask })" class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="phone">
                        Contact
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('farmer.phone') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="farmer.phone"
                        name="phone" x-ref="phone" type="text" min='0' placeholder="Contact">
                    @error('farmer.phone')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div x-data="{ mask: '0000000000' }" x-init="IMask($refs.other_phone, { mask })" class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="other_phone">
                        Autre contact
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('farmer.other_phone') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="farmer.other_phone"
                        name="other_phone" x-ref="other_phone" type="text" placeholder="Autre contact">
                    @error('farmer.other_phone')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="sub_prefecture">
                        Sous-préfecture
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('farmer.sub_prefecture') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="farmer.sub_prefecture"
                        name="sub_prefecture" id="sub_prefecture" type="tel" placeholder="Sous-préfecture">
                    @error('farmer.sub_prefecture')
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
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="residence">
                        Localité
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('farmer.residence') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="farmer.residence"
                        name="residence" id="residence" type="text" placeholder="Localité">
                    @error('farmer.residence')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" wire:loading.attr="disabled" wire:click="save" type="button">
                    <span wire:loading wire:target="save" class="custom-loader"> Chargement en cours ...</span>
                    <span wire:loading.remove>{{ __('Enregistrer') }}</span> 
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