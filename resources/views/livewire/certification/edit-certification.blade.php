<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span>{{ __('Modification de la certification') }}</span>
        </x-slot>

        <x-slot name="content">
            <div class="grid gap-4 sm:grid-cols-2 sm:gap-6">
                <div class="w-full px-3 mb-6 md:mb-0 col-span-2">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="name">
                        Nom de la certification
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('certification.name') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="certification.name"
                        name="name" id="name" type="text" placeholder="Nom de la certification">
                    @error('certification.name')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0 col-span-2">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="code">
                        Code de la certification
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('certification.code') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="certification.code"
                        name="code" id="code" type="text" placeholder="Code de la certification">
                    @error('certification.code')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="speculation_id">
                        Spéculation
                    </label>
                    <select
                        wire:model.lazy="certification.speculation_id"
                        class="block appearance-none w-full bg-gray-200 border
                        text-gray-700 py-3 px-4 pr-8 rounded leading-tight focus:outline-none focus:bg-white
                            focus:border-gray-500 {{ $errors->has('certification.speculation_id') ? ' border-red-500' : '' }}"
                        id="speculation_id" name="speculation_id">
                        <option value="">Sélectionner une spéculation</option>
                        @foreach($speculations as $speculation)
                            <option value="{{ $speculation->id }}">{{ $speculation->speculation_name }}</option>
                        @endforeach
                    </select>
                    @error('certification.speculation_id')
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