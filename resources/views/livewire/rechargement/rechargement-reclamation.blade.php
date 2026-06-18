<div class="z-50 w-full modal-lg">
    <x-custom-modal
        formAction="false"

        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-1 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            @if($typeRechargement == "BANQUE")
                <span class="px-3">{{ __('Réclamation Rechargement via Banque') }}</span>
            @else
                <span class="px-3">{{ __('Réclamation Rechargement via Point de vente PUSH') }}</span>
            @endif
        </x-slot>

        <x-slot name="content">
            <div class="grid gap-2 sm:grid-cols-2 sm:gap-2">

                <div class="w-full px-3 mb-1 md:mb-0">
                       <label for="">Reference Rechargement</label>
                       <input name="referenceRechargement" id="" wire:model="referenceRechargement" readonly class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                                py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('referenceRechargement') ? ' border-red-500' : '' }}">
                </div>

                <div class="w-full px-3 mb-1 md:mb-0">
                       <label for="">Montant</label>
                       <input name="montant" id="" wire:model="montant" readonly class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                                py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('montant') ? ' border-red-500' : '' }}">
                </div>

                <div class="w-full px-3 mb-1 md:mb-0">
                       <label for="">Matricule Coopéerative</label>
                       <input name="matriculeCooperative" id="" wire:model="matriculeCooperative" readonly class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                                py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('matriculeCooperative') ? ' border-red-500' : '' }}">
                </div>

                <div class="w-full px-3 mb-1 md:mb-0">
                       <label for="">Coopéerative</label>
                       <input name="cooperative" id="" wire:model="cooperative" readonly class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                                py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('cooperative') ? ' border-red-500' : '' }}">
                </div>


                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Nom & prénoms <span class="text-red-500">*</span></label>
                    <input type="text" wire:model.lazy="fullname"
                        placeholder="Entrez votre nom & prénoms"
                        x-on:keydown="if ($event.key.length === 1 && !/^[\p{L}\s'\-]$/u.test($event.key)) $event.preventDefault()"
                        x-on:paste="$event.preventDefault(); const pasted = ($event.clipboardData || window.clipboardData).getData('text').replace(/[^\p{L}\s'\-]/gu, ''); document.execCommand('insertText', false, pasted)"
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
            <div class="grid gap-2 my-2 sm:grid-cols-2 sm:gap-2">
                <div class="w-full px-3 mb-1 md:mb-0">
                    <label>Type de réclamation <span class="text-red-500">*</span></label>
                    <select name="typeReclamation" id="" wire:model="typeReclamation" class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                             py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('typeReclamation') ? ' border-red-500' : '' }}">
                        <option value="">Choississez le type</option>
                        @if($typeRechargement == "BANQUE")
                        <option value="Modification montant à recharger">Modification montant à recharger </option>
                        <option value="Annuler une demande ">Annuler une demande </option>
                        <option value="Supprimer une demande">Supprimer une demande</option>
                        @else
                        <option value="Erreur montant recharger">Erreur  montant recharger </option>
                        <option value="Retour de fonds">Retour de fonds </option>
                        @endif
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
            <div class="w-full px-3 mb-1 md:mb-0">
                    <label for="">Description</label>
                    <textarea rows="10" name="description" rows="3" id=""  wire:model="description" placeholder="Veuillez saisir votre réclamation ici" class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                    py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('description') ? ' border-red-500' : '' }}" ></textarea>
                    @error('description')
                        <p class="text-sm text-red-500">{{ $message }}</p>
                    @enderror
            </div>


        </x-slot>

        <x-slot name="buttons">
        <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" wire:loading.attr="disabled"  wire:click="save" type="button">
                    <span wire:loading wire:target="save" class="custom-loader"> Chargement en cours ...</span>
                    <span wire:loading.remove>{{ __('Envoyer') }}</span>
                </button>

            </span>

            <span class="flex w-full mt-3 rounded-md shadow-sm sm:mt-0 sm:w-auto">
                <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                {{ __('Fermer') }}
                </button>
            </span>
        </x-slot>

    </x-custom-modal>
</div>
