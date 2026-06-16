<div class="w-full modal-lg z-50">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-1 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ __('Réclamation — Dépôt Vente') }}</span>
        </x-slot>

        <x-slot name="content">

            {{-- Contexte transaction (lecture seule) --}}
            <div class="grid gap-2 sm:grid-cols-2 sm:gap-2">

                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Référence</label>
                    <input wire:model="reference" readonly
                        class="appearance-none block w-full bg-gray-100 text-gray-500 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none cursor-not-allowed">
                </div>

                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Date de la transaction</label>
                    <input wire:model="dateTransaction" readonly
                        class="appearance-none block w-full bg-gray-100 text-gray-500 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none cursor-not-allowed">
                </div>

                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Date d'échéance</label>
                    <input wire:model="dateEcheance" readonly
                        class="appearance-none block w-full bg-gray-100 text-gray-500 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none cursor-not-allowed">
                </div>

                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Producteur</label>
                    <input wire:model="producteur" readonly
                        class="appearance-none block w-full bg-gray-100 text-gray-500 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none cursor-not-allowed">
                </div>

                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Délégué</label>
                    <input wire:model="delegue" readonly
                        class="appearance-none block w-full bg-gray-100 text-gray-500 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none cursor-not-allowed">
                </div>

                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Montant (FCFA)</label>
                    <input wire:model="montant" readonly
                        class="appearance-none block w-full bg-gray-100 text-gray-500 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none cursor-not-allowed">
                </div>

                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Poids (Kg)</label>
                    <input wire:model="poids" readonly
                        class="appearance-none block w-full bg-gray-100 text-gray-500 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none cursor-not-allowed">
                </div>

            </div>

            {{-- Informations de l'initiateur --}}
            <div class="grid gap-2 sm:grid-cols-2 sm:gap-2 mt-3">

                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Nom & prénoms <span class="text-red-500">*</span></label>
                    <input type="text" wire:model="fullname" placeholder="Entrez votre nom & prénoms"
                        x-on:keydown="if ($event.key.length === 1 && !/^[\p{L}\s'\-]$/u.test($event.key)) $event.preventDefault()"
                        x-on:paste="$event.preventDefault(); const pasted = ($event.clipboardData || window.clipboardData).getData('text').replace(/[^\p{L}\s'\-]/gu, ''); document.execCommand('insertText', false, pasted)"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('fullname') ? 'border-red-500' : '' }}">
                    @error('fullname') <p class="text-red-500 text-sm">{{ $message }}</p> @enderror
                </div>

                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Email <span class="text-red-500">*</span></label>
                    <input type="email" wire:model="email" placeholder="Entrez votre email"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('email') ? 'border-red-500' : '' }}">
                    @error('email') <p class="text-red-500 text-sm">{{ $message }}</p> @enderror
                </div>

                <div class="w-full px-3 mb-1 md:mb-0"
                     x-data="{ mask: '00 00 00 00 00' }"
                     x-init="IMask($refs.contact, { mask })">
                    <label>Contact <span class="text-red-500">*</span></label>
                    <input type="text" x-ref="contact" wire:model="contact" placeholder="Entrez votre contact"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('contact') ? 'border-red-500' : '' }}">
                    @error('contact') <p class="text-red-500 text-sm">{{ $message }}</p> @enderror
                </div>

            </div>

            {{-- Type de réclamation & pièce jointe --}}
            <div class="grid gap-2 sm:grid-cols-2 sm:gap-2 my-2">

                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Type de réclamation <span class="text-red-500">*</span></label>
                    <select wire:model="typeReclamation"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('typeReclamation') ? 'border-red-500' : '' }}">
                        <option value="">Choisissez le type</option>

                        <option value="Montant du dépôt-vente incorrect">Montant du dépôt-vente incorrect</option>
                        <option value="Echec de paiement sur carte CCC">   Echec de paiement sur carte CCC</option>
                        <option value="Mise à jour du mode de paiement">Mise à jour du mode de paiement</option>
                        <option value="Suppression de la transaction">Suppression de la transaction</option>
                        <option value="Mise à jour information de la transaction">Mise à jour information de la transaction</option>

                        <option value="Autres">Autres</option>
                    </select>
                    @error('typeReclamation') <p class="text-red-500 text-sm">{{ $message }}</p> @enderror
                </div>

                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Pièce jointe <span class="text-xs text-gray-400">(JPG, PNG, PDF · max 2 Mo)</span></label>
                    <input type="file" wire:model="pieceJointe"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('pieceJointe') ? 'border-red-500' : '' }}">
                    @error('pieceJointe') <p class="text-red-500 text-sm">{{ $message }}</p> @enderror
                    <div wire:loading wire:target="pieceJointe" class="mt-1 text-sm text-gray-500">
                        Téléchargement en cours…
                    </div>
                </div>

            </div>

            {{-- Description --}}
            <div class="w-full px-3 mb-1 md:mb-0">
                <label>Description <span class="text-red-500">*</span></label>
                <textarea rows="3" wire:model.lazy="description"
                    placeholder="Décrivez votre réclamation"
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('description') ? 'border-red-500' : '' }}"></textarea>
                @error('description') <p class="text-red-500 text-sm">{{ $message }}</p> @enderror
            </div>

        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button type="button" class="btn-primary"
                    wire:loading.attr="disabled"
                    wire:click="save">
                    <span wire:loading wire:target="save" class="custom-loader">Envoi en cours…</span>
                    <span wire:loading.remove>{{ __('Envoyer') }}</span>
                </button>
            </span>
            <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto">
                <button type="button" class="btn-cancel" wire:click="$emit('closeModal')">
                    {{ __('Fermer') }}
                </button>
            </span>
        </x-slot>

    </x-custom-modal>
</div>
