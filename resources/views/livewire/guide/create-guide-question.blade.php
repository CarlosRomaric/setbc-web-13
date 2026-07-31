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

            {{-- Réponse : éditeur de texte enrichi (Trix) --}}
            <div class="w-full px-3 mb-6">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="guide-answer-editor">Réponse</label>

                {{--
                    LE CHAMP QUE LIVEWIRE SURVEILLE.
                    Trix y recopie son HTML tout seul (c'est le rôle de l'attribut
                    « input » sur <trix-editor> plus bas). Le .defer évite qu'une
                    requête parte à chaque touche : la valeur monte au serveur au
                    moment où l'on clique sur Enregistrer.
                --}}
                <input type="hidden" id="guide-answer-input" wire:model.defer="answer" value="{{ $answer }}">

                {{--
                    ⚠️ wire:ignore EST INDISPENSABLE ICI.
                    Trix construit sa propre structure HTML (barre d'outils, zone de
                    saisie). À chaque aller-retour, Livewire réécrit le DOM du
                    composant — et emporterait cette structure avec lui : l'éditeur
                    se retrouverait vidé ou dédoublé. wire:ignore lui dit de ne plus
                    toucher à cette portion.
                --}}
                <div wire:ignore>
                    <trix-editor
                        id="guide-answer-editor"
                        input="guide-answer-input"
                        placeholder="La réponse, en langage simple. Utilisez la barre d'outils pour mettre en forme."
                        class="guide-trix-editor bg-gray-100 rounded{{ $errors->has('answer') ? ' border-red-500' : '' }}"></trix-editor>
                </div>

                <p class="text-xs text-gray-400 mt-1">
                    Gras, italique, titres, listes et liens sont conservés. Les images ne le sont pas.
                </p>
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
