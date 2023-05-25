<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ __('Création d\'un utilisateur') }}@if(auth()->user()->isAgribusinessAdmin()) de coopérative @endif</span>
        </x-slot>

        <x-slot name="content">
            <div class="grid gap-4 sm:grid-cols-2 sm:gap-6">
               
              
                <div class="w-full px-3 mb-6 md:mb-0"> 
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="reference">
                        Matricule 
                    </label>
                    <input
                        class="del_mask appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('user.reference') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="user.reference"
                        name="reference" id="reference" type="text" placeholder="Matricule">
                    @error('user.reference')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="lastname">
                        Nom
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('user.lastname') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="user.lastname"
                        name="lastname" id="lastname" type="text" placeholder="Nom">
                    @error('user.lastname')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="firstname">
                        Prénoms
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('user.firstname') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="user.firstname"
                        name="firstname" id="firstname" type="text" placeholder="Prénoms">
                    @error('user.firstname')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                @if(!auth()->user()->isAgribusinessAdmin())
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="email">
                        Adresse email
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('user.email') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="user.email"
                        name="email" id="email" type="text" placeholder="Adresse email">
                    @error('user.email')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                @endif
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="username">
                        Nom d'utilisateur
                    </label>
                    <input
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('user.username') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="user.username"
                        name="username" id="username" type="text" placeholder="Nom d'utilisateur">
                    @error('user.username')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                @if(auth()->user()->isAgribusinessAdmin())
                <div x-data="{ mask: '00 00 00 00 00' }" x-init="IMask($refs.phone, { mask })" class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="phone">
                        Contact
                    </label>
                    <input
                        class="appearance-none block ci_mask w-full bg-gray-100 text-gray-700 border{{ $errors->has('user.phone') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="user.phone"
                        name="phone" x-ref="phone" type="text" placeholder="Contact">
                    @error('user.phone')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                @endif
                <div x-data="{ mask: '0000000000' }" x-init="IMask($refs.phone, { mask })" class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="phone">
                        Contact
                    </label>
                    <input
                        class="appearance-none block ci_mask w-full bg-gray-100 text-gray-700 border{{ $errors->has('user.phone') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="user.phone"
                        name="phone" x-ref="phone" type="text" placeholder="Contact">
                    @error('user.phone')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                   
                     
                    @if(!auth()->user()->isAgribusinessAdmin())

                    <div class="w-full px-3 mb-6 md:mb-0">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="type">
                            Type d'utilisateur
                        </label>
                        <div class="relative">
                            <select
                                wire:model.lazy="type"
                                class="block appearance-none w-full bg-gray-200 border
                                text-gray-700 py-3 px-4 pr-8 rounded leading-tight focus:outline-none focus:bg-white
                                focus:border-gray-500 {{ $errors->has('type') ? ' border-red-500' : '' }}" name="type"
                                id="type">
                                <option value="">Sélectionner le type d'utilisateur</option>
                                @if (!auth()->user()->isAgribusinessAdmin() && !auth()->user()->isDelegue())
                                    <option value="ACHETEUR">ACHETEUR</option>
                                @endif
                                @if (!auth()->user()->isBuyerAdmin() && !auth()->user()->isPisteur() && !auth()->user()->isDelegue())
                                    <option value="DELEGUE">DELEGUE</option>
                                    <option value="ADG">ADG</option>
                                    
                                @endif
                                @if (!auth()->user()->isAgribusinessAdmin() && !auth()->user()->isPisteur() && !auth()->user()->isDelegue())
                                    <option value="PISTEUR">PISTEUR</option>
                                @endif
                                @if (auth()->user()->type!=='CONSEIL' && !auth()->user()->isDelegue() && !auth()->user()->isPisteur())
                                    <option value="MAGASINIER">MAGASINIER</option>
                                @endif
                                @if (auth()->user()->isDeveloper())
                                    <option value="AUTRES">AUTRES</option>
                                @endif
                                @if (!auth()->user()->isBuyerAdmin() && !auth()->user()->isPisteur() && !auth()->user()->isAgribusinessAdmin() && !auth()->user()->isDelegue())
                                    <option value="CONSEIL">CONSEIL</option>
                                @endif
                                @if (!auth()->user()->isBuyerAdmin() && !auth()->user()->isPisteur() && !auth()->user()->isAgribusinessAdmin())
                                    <option value="ADG">ADG</option>
                                    <option value="DELEGATION">DELEGATION</option>
                                    <option value="COOPERATIVE">COOPERATIVE</option>
                                @endif
                                @if (auth()->user()->isPanelysAgent() || auth()->user()->isDeveloper())
                                    <option value="PANELYS">PANELYS</option>
                                    <option value="PARTNER">PARTNER</option>
                                @endif
                            
                            </select>
                        

                            <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-gray-700">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path d="M9.293 12.95l.707.707L15.657 8l-1.414-1.414L10 10.828 5.757 6.586 4.343 8z"/>
                                </svg>
                            </div>
                        </div>
                        @error('type')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                        @enderror
                    </div>
                  
                    @if ($showingAgribusiness)
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="agribusiness_id">
                            Coopérative
                        </label>
                        <div class="relative">
                            <select
                                wire:model.lazy="user.agribusiness_id"
                                class="block appearance-none w-full bg-gray-200 border
                                text-gray-700 py-3 px-4 pr-8 rounded leading-tight focus:outline-none focus:bg-white
                                focus:border-gray-500 {{ $errors->has('user.agribusiness_id') ? ' border-red-500' : '' }}"
                                id="gender">
                                <option value="">Sélectionner la coopérative</option>
                                    @if(auth()->user()->isAgribusinessAdmin())
                                            <option value="{{ auth()->user()->agribusiness->id }}" selected="selected">{{ auth()->user()->agribusiness->name }}</option>
                                    @else
                                        @foreach($agribusinesses as $agribusiness)
                                            <option value="{{ $agribusiness->id }}">{{ $agribusiness->name }}</option>
                                        @endforeach
                                    @endif

                            </select>
                            <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-gray-700">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path d="M9.293 12.95l.707.707L15.657 8l-1.414-1.414L10 10.828 5.757 6.586 4.343 8z"/></svg>
                            </div>
                        </div>
                        @error('user.agribusiness_id')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                        @enderror
                    </div>
                    @endif

                    @if ($showingBuyer)
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="buyer_id">
                            Acheteur
                        </label>
                        <div class="relative">
                            <select
                                wire:model.lazy="user.buyer_id"
                                class="block appearance-none w-full bg-gray-200 border
                                text-gray-700 py-3 px-4 pr-8 rounded leading-tight focus:outline-none focus:bg-white
                                focus:border-gray-500 {{ $errors->has('user.buyer_id') ? ' border-red-500' : '' }}"
                                id="buyer_id" name="buyer_id">
                                <option value="">Sélectionner l'acheteur</option>
                                @foreach($buyers as $buyer)
                                    <option value="{{ $buyer->id }}">{{ $buyer->name ?: "{$buyer->lastname} {$buyer->firstname}" }}</option>
                                @endforeach
                            </select>
                            <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-gray-700">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path d="M9.293 12.95l.707.707L15.657 8l-1.414-1.414L10 10.828 5.757 6.586 4.343 8z"/></svg>
                            </div>
                        </div>
                        @error('user.buyer_id')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                        @enderror
                    </div>
                    @endif
                    
                    @if ($showingDelegation)
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="buyer_id">
                            Delegations
                        </label>
                        <div class="relative">
                            <select
                                wire:model.lazy="user.delegation_id"
                                class="block appearance-none w-full bg-gray-200 border
                                text-gray-700 py-3 px-4 pr-8 rounded leading-tight focus:outline-none focus:bg-white
                                focus:border-gray-500 ">
                                <option value="">Sélectionner une delegation</option>
                                @foreach($delegations as $delegation)
                                    <option value="{{ $delegation->id }}">{{ $delegation->delegation_name }}</option>
                                @endforeach
                            </select>
                            <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-gray-700">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path d="M9.293 12.95l.707.707L15.657 8l-1.414-1.414L10 10.828 5.757 6.586 4.343 8z"/></svg>
                            </div>
                        </div>
                        @error('user.delegation_id')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                        @enderror
                    </div>
                    @endif
                                
                    @if ($showingBuyer || $showingAgribusiness || $showingDelegation)

                    @endif
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="password">
                            Mot de passe
                        </label>
                        <input
                            class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('password') ? ' border-red-500' : '' }} rounded
                                py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                            wire:model.lazy="password"
                            name="password" id="password" type="password" placeholder="Mot de passe">
                        @error('password')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="password_confirmation">
                            Confirmation du mot de passe
                        </label>
                        <input
                            class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('password_confirmation') ? ' border-red-500' : '' }} rounded
                                py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                            wire:model.lazy="password_confirmation"
                            name="password_confirmation" id="password_confirmation" type="password" placeholder="Confirmation du mot de passe">
                        @error('password_confirmation')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                        @enderror
                    </div>
                    @endif
            </div>
        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary"  wire:loading.attr="disabled" :disabled="loading" wire:click="save" type="button">
                    <span wire:loading wire:target="save" class="custom-loader"> Chargement en cours ...</span>
                    <span wire:loading.remove wire:target="save">  {{ __('Enregistrer') }}</span> 
                    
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


