<div class="w-full">
    <x-custom-modal formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5" footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
        <x-slot name="title">
            <span class="px-3">{{ __('Demande de rechargement') }}</span>
        </x-slot>

        <x-slot name="content">
            <div class="rechargement grid gap-4 sm:grid-cols-2 sm:gap-6">
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="amount">
                        Initiateur
                    </label>
                    @error('rechargement.autor')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <input readonly class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('rechargement.autor') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="rechargement.autor" type="text" placeholder="Initiateur">
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="amount">
                        Montant du dépôt (FCFA)
                    </label>
                    @error('amount')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                    {{--
                        Aucun frais n'est applicable au rechargement par banque : le
                        montant depose EST le montant recharge. Les champs « Frais »
                        et « Montant hors Frais » qui les distinguaient ne sont donc
                        plus affiches.

                        Mais c'est « rechargement.amount » qui porte la regle de
                        validation et qui est enregistre, pas le champ ci-dessus. Son
                        message d'erreur est rattache ici, au seul champ que
                        l'utilisateur peut corriger.
                    --}}
                    @error('rechargement.amount')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                {{-- ⚠️ AUCUN PLAFOND SUR LE MONTANT, ET « max » EST RETIRÉ POUR DE BON.

                     IMask ne corrige pas après coup : sans l'option « autofix », il
                     REFUSE la frappe qui ferait sortir la valeur de l'intervalle. Le
                     contrôle s'appliquant à chaque caractère, un plafond à
                     100 000 000 rendait impossible tout montant à neuf chiffres
                     commençant par 2 ou plus : en tapant 4 puis huit zéros, le
                     neuvième chiffre portait la valeur intermédiaire à 400 000 000 et
                     la touche était ignorée. L'utilisateur restait bloqué à
                     40 000 000, sans message, sans comprendre.

                     Le plancher « min » est conservé : c'est un montant minimum de
                     dépôt, pas une limite haute, et il ne bloque aucune saisie en
                     cours (une valeur intermédiaire inférieure au minimum reste
                     acceptée tant qu'on tape).

                     ⚠️ La colonne doit rester en decimal. Elle était en float, qui
                     arrondissait silencieusement au-delà de 16,7 millions — voir la
                     migration change_rechargement_amounts_to_decimal. Sans elle,
                     retirer ce plafond ne ferait qu'autoriser des montants plus
                     grands, donc plus faux. --}}
                <div class="w-full px-3 mb-6 md:mb-0"
                    x-data="{ mask: Number, thousandsSeparator: ' ', signed: false, min: 1000 }"
                    x-init="IMask($refs.amount, { mask, thousandsSeparator, signed, min })">
                    <input class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('amount') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="amount" type="text" placeholder="Montant" x-ref="amount">
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="date">
                        Date de l'opération
                    </label>
                    @error('rechargement.date')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <input readonly class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('rechargement.date') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="rechargement.date" id="date" type="text" placeholder="Date">
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="title">
                        Libellé de l'opération
                    </label>
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <input class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('rechargement.title') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="rechargement.title" id="title" type="text"
                        placeholder="Libellé de l'opération">
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="title">
                        Delegation Regionale
                    </label>
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <input wire:model.lazy="delegation" readonly class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" type="text"
                        placeholder="entrer la delegation" id="">
                    </input>
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="title">
                        Ville / Localité
                    </label>
                </div>
                <div class="w-full px-3 mb-6 md:mb-0">
                    <input class="appearance-none block w-full bg-gray-100 text-gray-700 border {{ $errors->has('rechargement.locality') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        wire:model.lazy="rechargement.locality" id="title" type="text"
                        placeholder="Entrez la la ville / localité">
                </div>

                <div class="w-full px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mt-3" for="title">
                        Liste des Banques

                    </label>

                </div>
                <div class="w-full px-3 mb-6 md:mb-0">

                    <select name="rechargement.bank" id="" wire:model="rechargement.bank"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border  rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white {{ $errors->has('rechargement.bank') ? ' border-red-500' : '' }}">
                        <option value=" ">Choisissez la banque</option>
                        {{--
                        <option value="SGBCI">SGBCI</option>
                        <option value="BNI">BNI</option>
                        <option value="BACI">BACI</option>
                        --}}

                        @foreach ($banks as $bank)
                            <option value="{{ $bank->name }}">{{ $bank->name }}</option>
                        @endforeach

                    </select>


                </div>
            </div>

            <div class="w-full px-3 mb-6 md:mb-0">
                <br>
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold my-3" for="pj">
                    Pièce jointe <small> (jpg, png ou pdf - 20 Mo maxi) </small>
                </label>

            </div>
            <div class="w-full px-3 mb-6 md:mb-0">
                <input accept="image/jpeg,image/png,application/pdf" class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('pj') ? ' border-red-500' : '' }} rounded
                            py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                    wire:model="pj" type="file">
                @error('pj')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                @enderror
            </div>

        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" wire:loading.attr="disabled" wire:click="save" type="button">
                    <span wire:loading wire:target="save" class="custom-loader"> Chargement en cours ...</span>
                    <span wire:loading.remove>{{ __('Envoyer la demande') }}</span>
                </button>
                <!-- <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto" >
                    <button class="btn-primary">
                        
                    </button>
                </span> -->
            </span>
            <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto">
                <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                    {{ __('Annuler') }}
                </button>
            </span>
        </x-slot>

    </x-custom-modal>
</div>