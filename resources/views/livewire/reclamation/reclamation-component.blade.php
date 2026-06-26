<div class="z-50 w-full modal-lg">
    <x-custom-modal
        formAction="false"

        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-1 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ __('Réclamation') }}</span>
        </x-slot>

        <x-slot name="content">
            <div class="grid gap-2 sm:grid-cols-2 sm:gap-2">

                <div class="w-full px-3 mb-1 md:mb-0">
                       <label for="">Référence</label>
                       <input name="reference" id="" wire:model="reference" readonly class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                                py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('reference') ? ' border-red-500' : '' }}">
                </div>
                <div class="w-full px-3 mb-1 md:mb-0">
                       <label for="">Date de la transaction</label>
                       <input name="date" id="" wire:model="dateTransaction" readonly class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                                py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('dateTransaction') ? ' border-red-500' : '' }}">
                </div>
                <div class="w-full px-3 mb-1 md:mb-0">
                       <label for="">Délégué</label>
                       <input name="delegue" id="" wire:model="delegue" readonly class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                                py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('delegue') ? ' border-red-500' : '' }}">
                </div>
                <div class="w-full px-3 mb-1 md:mb-0">
                       <label for="">Producteur</label>
                       <input name="producteur" id="" wire:model="producteur" readonly class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                                py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('producteur') ? ' border-red-500' : '' }}">
                </div>
                <div class="w-full px-3 mb-1 md:mb-0">
                       <label for="">Montant</label>
                       <input name="montant" id="" wire:model="montant" readonly class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                                py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('montant') ? ' border-red-500' : '' }}">
                </div>


                <div class="w-full px-3 mb-1 md:mb-0">
                       <label for="">Poids</label>
                       <input name="poids" id="" wire:model="poids" readonly class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                                py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('poids') ? ' border-red-500' : '' }}">
                </div>
                <div class="w-full px-3 mb-1 md:mb-0">
                       <label for="">Nom & prénoms <span class="text-red-500">*</span></label>
                       <input name="fullname" type="text" id="" wire:model="fullname" placeholder="Entrez votre nom & prénoms"
                           x-on:keydown="if ($event.key.length === 1 && !/^[\p{L}\s'\-]$/u.test($event.key)) $event.preventDefault()"
                           x-on:paste="$event.preventDefault(); const pasted = ($event.clipboardData || window.clipboardData).getData('text').replace(/[^\p{L}\s'\-]/gu, ''); document.execCommand('insertText', false, pasted)"
                           class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                       py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('fullname') ? ' border-red-500' : '' }}">
                       @error('fullname')
                            <p class="text-sm text-red-500">{{ $message }}</p>
                       @enderror
                </div>

                <div class="w-full px-3 mb-1 md:mb-0">
                       <label for="">Email <span class="text-red-500">*</span></label>
                       <input name="email" id="" placeholder="Entrez votre email" type="email" wire:model="email"  class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                       py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('email') ? ' border-red-500' : '' }}">

                        @error('email')
                            <p class="text-sm text-red-500">{{ $message }}</p>
                        @enderror
                </div>

                <div class="w-full px-3 mb-1 md:mb-0" x-data="{ mask: '00 00 00 00 00' }" x-init="IMask($refs.contact, { mask })">
                       <label for="">Contact <span class="text-red-500">*</span></label>
                       <input type="text" name="contact" x-ref="contact" id="" placeholder="Entrez votre contact"  wire:model="contact"  class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                                py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('email') ? ' border-red-500' : '' }}">
                        @error('contact')
                            <p class="text-sm text-red-500">{{ $message }}</p>
                        @enderror
                </div>





            </div>
            <div class="grid gap-2 my-2 sm:grid-cols-2 sm:gap-2">
                <div class="w-full px-3 mb-1 md:mb-0">
                    <label for="">Type de réclamation <span class="text-red-500">*</span></label>
                    <select name="typeReclamation" id="" wire:model="typeReclamation" class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                             py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('typeReclamation') ? ' border-red-500' : '' }}">
                        <option value="">Choississez le type</option>
                        <option value="Mise à jour du statut de paiement ">Mise à jour du statut de paiement</option>
                        <option value="Achat réglé en espèce sur le terrain">Achat réglé en espèce sur le terrain</option>
                        <option value="Poids incorrect">Poids incorrect</option>
                        <option value="Montant incorrect">Montant incorrect</option>
                        <option value="Information d'achat incomplète">Information d'achat incomplète</option>
                        <option value="Achat à supprimer">Achat à supprimer</option>
                        <option value="Echec de paiement sur carte CCC">Echec de paiement sur carte CCC</option>
                        <option value="Affichage multiple de l'achat">Affichage multiple de l'achat</option>
                        <option value="Achat non visible sur le TPE">Achat non visible sur le TPE</option>
                        <option value="Doublon de scellé">Doublon de scellé</option>
                        <option value="Autres">Autres</option>

                    </select>
                    @error('typeReclamation')
                        <p class="text-sm text-red-500">{{ $message }}</p>
                     @enderror

                </div>
                <div class="w-full px-3 mb-1 md:mb-0">
                    <label for="">Pièce Jointe</label>
                    <input name="pieceJointe" id="" type="file"  wire:model="pieceJointe" class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                    py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('pieceJointe') ? ' border-red-500' : '' }}">
                </div>



            </div>
            <div class="w-full px-3 mb-1 md:mb-0">
                    <label for="">Description <span class="text-red-500">*</span></label>
                    <textarea rows="10" name="description" rows="3" id=""  wire:model="description" placeholder="Entrez la description de votre réclamation" class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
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
