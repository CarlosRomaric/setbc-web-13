<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ $editingId ? __('Modifier la règle de frais') : __('Ajouter une règle de frais') }}</span>
        </x-slot>

        <x-slot name="content">
            <p class="text-sm text-gray-500 mb-5 px-3">
                Une règle répond à une seule question : <b>« pour un montant compris entre X et Y, chez
                tel opérateur, combien affiche-t-on de frais ? »</b>
            </p>

            {{-- Opérateur + forme de tarif --}}
            <div class="flex flex-wrap w-full mb-6">
                <div class="w-full md:w-1/2 px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="operator">Opérateur</label>
                    <select wire:model="operator" id="operator"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white">
                        {{-- La valeur vide = la règle générale, qui sert de repli
                             pour tous les opérateurs sans tarif propre. --}}
                        <option value="">Tous les opérateurs (règle générale)</option>
                        @foreach ($operators as $key => $name)
                            <option value="{{ $key }}">{{ $name }}</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-400 mt-1">Un tarif nommé l'emporte toujours sur la règle générale.</p>
                    @error('operator') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
                </div>

                <div class="w-full md:w-1/2 px-3">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="kind">Forme du tarif</label>
                    {{-- wire:model (et non .defer) : changer la forme doit masquer
                         ou révéler les champs correspondants tout de suite. --}}
                    <select wire:model="kind" id="kind"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white">
                        @foreach ($kinds as $key => $name)
                            <option value="{{ $key }}">{{ $name }}</option>
                        @endforeach
                    </select>
                    @error('kind') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
                </div>
            </div>

            {{-- Tranche de montant --}}
            <div class="w-full px-3 mb-2">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2">Tranche de montant (FCFA)</label>
            </div>
            <div class="flex flex-wrap w-full mb-6">
                <div class="w-full md:w-1/2 px-3 mb-6 md:mb-0">
                    <input type="number" min="0" wire:model.defer="minAmount" placeholder="À partir de"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('minAmount') ? ' border-red-500' : '' }} rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white">
                    <p class="text-xs text-gray-400 mt-1">À partir de (0 pour partir de zéro)</p>
                    @error('minAmount') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="w-full md:w-1/2 px-3">
                    <input type="number" min="0" wire:model.defer="maxAmount" placeholder="Jusqu'à"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('maxAmount') ? ' border-red-500' : '' }} rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white">
                    <p class="text-xs text-gray-400 mt-1">Jusqu'à — <b>laisser vide</b> pour « et au-delà »</p>
                    @error('maxAmount') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
                </div>
            </div>

            {{-- Le tarif lui-même. Chaque champ n'apparaît que s'il sert : afficher
                 un taux sur un tarif fixe invite à le remplir « au cas où », et
                 c'est ainsi qu'on saisit des frais que personne n'a voulus. --}}
            <div class="flex flex-wrap w-full mb-6">
                @if ($showFixed)
                    <div class="w-full md:w-1/2 px-3 mb-6 md:mb-0">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="fixedAmount">Part fixe (FCFA)</label>
                        <input type="number" min="0" wire:model.defer="fixedAmount" id="fixedAmount"
                            class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('fixedAmount') ? ' border-red-500' : '' }} rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white">
                        @error('fixedAmount') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
                    </div>
                @endif

                @if ($showPercent)
                    <div class="w-full md:w-1/2 px-3">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="percentRate">Taux (%)</label>
                        <input type="number" step="0.001" min="0" max="100" wire:model.defer="percentRate" id="percentRate"
                            class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('percentRate') ? ' border-red-500' : '' }} rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white">
                        {{-- Le piège classique : saisir 0,015 en croyant écrire 1,5 %. --}}
                        <p class="text-xs text-gray-400 mt-1">En pourcentage : saisissez <b>1,5</b> pour 1,5 % (et non 0,015)</p>
                        @error('percentRate') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
                    </div>
                @endif
            </div>

            {{-- Plancher / plafond de frais --}}
            <div class="flex flex-wrap w-full mb-6">
                <div class="w-full md:w-1/2 px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="minFee">Plancher de frais (FCFA)</label>
                    <input type="number" min="0" wire:model.defer="minFee" id="minFee"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('minFee') ? ' border-red-500' : '' }} rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white">
                    <p class="text-xs text-gray-400 mt-1">Facultatif — laisser vide s'il n'y en a pas</p>
                    @error('minFee') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="w-full md:w-1/2 px-3">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="maxFee">Plafond de frais (FCFA)</label>
                    <input type="number" min="0" wire:model.defer="maxFee" id="maxFee"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('maxFee') ? ' border-red-500' : '' }} rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white">
                    <p class="text-xs text-gray-400 mt-1">Facultatif — ex. « 1 %, au maximum 2 000 F »</p>
                    @error('maxFee') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
                </div>
            </div>

            {{-- Libellé mobile --}}
            <div class="w-full px-3 mb-6">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="label">Libellé affiché dans l'application</label>
                <input type="text" wire:model.defer="label" id="label" placeholder="Ex. : Frais Orange Money"
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('label') ? ' border-red-500' : '' }} rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white">
                <p class="text-xs text-gray-400 mt-1">Facultatif — à défaut, le mobile affiche « Frais Mobile Money »</p>
                @error('label') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
            </div>

            {{--
                L'APERÇU. On y voit le tarif appliqué à un montant d'exemple, avant
                d'enregistrer. « 1,5 % plafonné à 2 000 F » est une phrase qu'on
                croit comprendre jusqu'à la voir tourner sur 500 000 F.
            --}}
            <div class="w-full px-3 mb-6">
                <div class="p-4 rounded" style="background:#f2f5f6;">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="previewAmount">Aperçu</label>
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="text-sm text-gray-600">Pour un achat de</span>
                        {{-- wire:model sans .defer : l'aperçu doit suivre la frappe. --}}
                        <input type="number" min="0" wire:model="previewAmount" id="previewAmount"
                            class="appearance-none w-40 bg-white text-gray-700 border rounded py-2 px-3 leading-tight focus:outline-none">
                        <span class="text-sm text-gray-600">F, les frais affichés seront de</span>
                        <span class="text-lg font-bold" style="color:#4d6b10;">
                            {{ $this->previewFee === null ? '—' : number_format($this->previewFee, 0, ',', ' ') . ' F' }}
                        </span>
                    </div>
                    <p class="text-xs text-gray-400 mt-2">
                        L'aperçu applique la règle telle qu'elle est saisie ci-dessus, sans vérifier que le
                        montant tombe dans la tranche.
                    </p>
                </div>
            </div>

            {{-- État --}}
            <div class="w-full px-3 mb-2">
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" wire:model.defer="isActive" class="rounded border-gray-300">
                    <span>Active (envoyée à l'application mobile)</span>
                </label>
            </div>
        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" wire:click="save" type="button">
                    {{ $editingId ? __('Enregistrer les modifications') : __('Ajouter la règle') }}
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
