<div class="z-50 w-full modal-lg">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-1 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ __('Nouvelle réclamation') }}</span>
        </x-slot>

        <x-slot name="content">

            {{-- Contexte coopérative (lecture seule) --}}
            <div class="grid gap-2 mb-2 sm:grid-cols-2 sm:gap-2">
                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Coopérative</label>
                    <input wire:model="cooperative" readonly
                        class="block w-full px-4 py-1 mb-1 leading-tight text-gray-500 bg-gray-100 border rounded appearance-none cursor-not-allowed focus:outline-none">
                </div>
                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Matricule coopérative</label>
                    <input wire:model="matriculeCoop" readonly
                        class="block w-full px-4 py-1 mb-1 leading-tight text-gray-500 bg-gray-100 border rounded appearance-none cursor-not-allowed focus:outline-none">
                </div>
            </div>

            {{-- Informations de l'initiateur --}}
            <div class="grid gap-2 sm:grid-cols-2 sm:gap-2">

                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Nom & prénoms <span class="text-red-500">*</span></label>
                    <input type="text" wire:model.lazy="fullname"
                        placeholder="Entrez votre nom & prénoms"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('fullname') ? 'border-red-500' : '' }}">
                    @error('fullname')
                        <p class="text-sm text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Email <span class="text-red-500">*</span></label>
                    <input type="email" wire:model.lazy="email"
                        placeholder="Entrez votre email"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('email') ? 'border-red-500' : '' }}">
                    @error('email')
                        <p class="text-sm text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div class="w-full px-3 mb-1 md:mb-0"
                     x-data="{ mask: '00 00 00 00 00' }"
                     x-init="IMask($refs.contact, { mask })">
                    <label>Contact <span class="text-red-500">*</span></label>
                    <input type="text" x-ref="contact" wire:model="contact"
                        placeholder="Entrez votre contact"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('contact') ? 'border-red-500' : '' }}">
                    @error('contact')
                        <p class="text-sm text-red-500">{{ $message }}</p>
                    @enderror
                </div>

            </div>

            {{-- Motif, type de réclamation & pièce jointe --}}
            <div class="grid gap-2 my-2 sm:grid-cols-2 sm:gap-2">

                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Motif</label>
                    <select wire:model="motif"
                        class="block w-full px-4 py-1 mb-1 leading-tight text-gray-700 bg-gray-100 border rounded appearance-none focus:outline-none focus:bg-white">
                        <option value="">Choisissez le motif</option>
                        <option value="Mise à jour information d'utilisateur">Mise à jour information d'utilisateur</option>
                        <option value="Autres réclamations">Autres réclamations</option>
                    </select>
                </div>

                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Type de réclamation <span class="text-red-500">*</span></label>
                    <select wire:model="typeReclamation"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('typeReclamation') ? 'border-red-500' : '' }}">
                        <option value="">Choisissez le type</option>
                        <option value="Mise à jour du numéro de rechargement">Mise à jour du numéro de rechargement</option>
                        <option value="Mise à jour identifiant de connexion">Mise à jour identifiant de connexion</option>
                        <option value="Mise à jour de matricule">Mise à jour de matricule</option>
                        <option value="Mise à jour du mail du manager">Mise à jour du mail du manager</option>
                        <option value="Mise à jour du département de la coopérative">Mise à jour du département de la coopérative</option>
                        <option value="Mise à jour de la dénomination de la coopérative">Mise à jour de la dénomination de la coopérative</option>
                        <option value="Demande d'affectation de délégué">Demande d'affectation de délégué</option>
                        <option value="Demande régularisation de fonds">Demande régularisation de fonds</option>
                        <option value="Rechargement via POS erroné">Rechargement via POS erroné</option>
                        <option value="Transfert de données">Transfert de données</option>
                        <option value="Autres">Autres</option>
                    </select>
                    @error('typeReclamation')
                        <p class="text-sm text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Pièce jointe <span class="text-xs text-gray-400">(JPG, PNG, PDF · max 2 Mo)</span></label>
                    <input type="file" wire:model="pieceJointe"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('pieceJointe') ? 'border-red-500' : '' }}">
                    @error('pieceJointe')
                        <p class="text-sm text-red-500">{{ $message }}</p>
                    @enderror
                    <div wire:loading wire:target="pieceJointe" class="mt-1 text-sm text-gray-500">
                        Téléchargement en cours…
                    </div>
                </div>

            </div>

            {{-- Description --}}
            <div class="w-full px-3 mb-1 md:mb-0">
                <label>Description <span class="text-red-500">*</span></label>
                <textarea rows="3" wire:model.lazy="description"
                    placeholder="Expliquer votre réclamation (10 caractères minimum)"
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('description') ? 'border-red-500' : '' }}"></textarea>
                @error('description')
                    <p class="text-sm text-red-500">{{ $message }}</p>
                @enderror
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
            <span class="flex w-full mt-3 rounded-md shadow-sm sm:mt-0 sm:w-auto">
                <button type="button" class="btn-cancel" wire:click="$emit('closeModal')">
                    {{ __('Fermer') }}
                </button>
            </span>
        </x-slot>

    </x-custom-modal>
</div>
