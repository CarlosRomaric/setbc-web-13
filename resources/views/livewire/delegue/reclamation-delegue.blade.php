<div class="w-full modal-lg z-50">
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
                       <label for="">Matricule</label>
                       <input name="matriculeDelegue" id="" wire:model="matriculeDelegue" readonly class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                                py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('matriculeDelegue') ? ' border-red-500' : '' }}">
                </div>
               
                <div class="w-full px-3 mb-1 md:mb-0">
                       <label for="">Délégué</label>
                       <input name="delegueFullname" id="" wire:model="delegueFullname" readonly class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                                py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('delegueFullname') ? ' border-red-500' : '' }}">
                </div>

                <div class="w-full px-3 mb-1 md:mb-0">
                       <label for="">Contact Délégué</label>
                       <input name="contactDelegue" id="" wire:model="contactDelegue" readonly class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                                py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('contactDelegue') ? ' border-red-500' : '' }}">
                </div>
               
               
                <div class="w-full px-3 mb-1 md:mb-0">
                       <label for="">Nom & prénoms</label>
                       <input name="fullname" type="text" id="" wire:model="fullname" placeholder="Entrez votre nom & prénoms" class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                       py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('fullname') ? ' border-red-500' : '' }}">
                       @error('fullname')
                            <p class="text-red-500 text-sm">{{ $message }}</p>
                       @enderror
                </div>

                <div class="w-full px-3 mb-1 md:mb-0">
                       <label for="">Email</label>
                       <input name="email" id="" placeholder="Entrez votre email" type="email" wire:model="email"  class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                       py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('email') ? ' border-red-500' : '' }}">

                        @error('email')
                            <p class="text-red-500 text-sm">{{ $message }}</p>
                        @enderror
                </div>

                <div class="w-full px-3 mb-1 md:mb-0" x-data="{ mask: '00 00 00 00 00' }" x-init="IMask($refs.contact, { mask })">
                       <label for="">Contact</label>
                       <input type="text" name="contact" x-ref="contact" id="" placeholder="Entrez votre contact"  wire:model="contact"  class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                                py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('email') ? ' border-red-500' : '' }}">
                        @error('contact')
                            <p class="text-red-500 text-sm">{{ $message }}</p>
                        @enderror
                </div>

            </div>
            <div class="grid gap-2 sm:grid-cols-2 sm:gap-2 my-2">
                <div class="w-full px-3 mb-1 md:mb-0">
                    <label for="">Type de réclamation</label>
                    <select name="typeReclamation" id="" wire:model="typeReclamation" class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                             py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('typeReclamation') ? ' border-red-500' : '' }}">
                        <option value="">Choississez le type</option>
                        <option value="Mise à jour information du delegué ">Mise à jour information du delegué</option>
                        <option value="Suppression compte délégué">Suppression compte délégué</option>
                        <option value="Assistance _ TPE">Assistance _ TPE</option>
                        <option value="Autres">Autres</option>
                             
                    </select>
                    @error('typeReclamation')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                     @enderror
                    
                </div>
                <div class="w-full px-3 mb-1 md:mb-0">
                    <label for="">Pièce Jointe</label>
                    <input name="pieceJointe" id="" type="file"  wire:model="pieceJointe" class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                    py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('pieceJointe') ? ' border-red-500' : '' }}">
                </div>

               

            </div>
            <div class="w-full px-3 mb-1 md:mb-0">
                    <label for="">Description</label>
                    <textarea name="description" rows="3" id=""  wire:model="description" placeholder="Entrez la description de votre réclamation" class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                    py-1 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('description') ? ' border-red-500' : '' }}" ></textarea>
                    @error('description')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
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
           
            <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto">
                <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                {{ __('Fermer') }}
                </button>
            </span> 
        </x-slot>

    </x-custom-modal>
</div>