<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ $editingId ? __('Modifier la question') : __('Ajouter une question') }}</span>
        </x-slot>

        <x-slot name="content">
            <p class="text-sm text-gray-500 mb-5 px-3">
                La question apparaîtra dans le guide, pour les publics que vous cochez.
            </p>

            {{-- Question --}}
            <div class="w-full px-3 mb-6">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="question">Question</label>
                <input type="text" wire:model.defer="question" id="question"
                    placeholder="Ex. : Comment enregistrer un achat ?"
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('question') ? ' border-red-500' : '' }} rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white">
                @error('question') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
            </div>

            {{-- Réponse --}}
            <div class="w-full px-3 mb-6">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="answer">Réponse</label>
                <textarea wire:model.defer="answer" id="answer" rows="5"
                    placeholder="La réponse, en langage simple. Les retours à la ligne sont conservés."
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('answer') ? ' border-red-500' : '' }} rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white"></textarea>
                @error('answer') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
            </div>

            {{-- Publics --}}
            <div class="w-full px-3 mb-6">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2">Publics concernés</label>
                <div class="flex flex-wrap gap-4">
                    @foreach ($audiences as $key => $label)
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" wire:model.defer="selectedAudiences" value="{{ $key }}"
                                   class="rounded border-gray-300">
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                @error('selectedAudiences') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
            </div>

            {{-- Ordre + Publiée --}}
            <div class="flex flex-wrap items-end gap-6 w-full px-3 mb-2">
                <div>
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="position">Ordre d'affichage</label>
                    <input type="number" min="0" wire:model.defer="position" id="position"
                        class="appearance-none block w-32 bg-gray-100 text-gray-700 border rounded py-2 px-4 leading-tight focus:outline-none focus:bg-white">
                    <p class="text-xs text-gray-400 mt-1">Plus petit = plus haut</p>
                </div>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700 mb-1">
                    <input type="checkbox" wire:model.defer="isActive" class="rounded border-gray-300">
                    <span>Publiée (visible dans le guide)</span>
                </label>
            </div>
        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" wire:click="save" type="button">
                    {{ $editingId ? __('Enregistrer les modifications') : __('Ajouter la question') }}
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
