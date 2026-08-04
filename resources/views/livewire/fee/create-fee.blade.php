<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ $editingId ? __('Modifier le barème') : __('Nouveau barème de frais') }}</span>
        </x-slot>

        <x-slot name="content">
            <p class="text-sm text-gray-500 mb-5 px-3">
                Les taux de frais affichés au délégué et au producteur avant la validation d'un achat,
                selon le canal de règlement. <b>Rien n'est prélevé.</b>
            </p>

            <div class="flex flex-wrap w-full mb-6">
                {{-- Taux Mobile Money.
                     max=100 sur le champ ET dans la validation serveur : l'attribut
                     HTML n'est qu'un confort de saisie, le navigateur n'est jamais
                     ce qui garantit une règle. --}}
                <div class="w-full md:w-1/2 px-3 mb-6 md:mb-0">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="feesMobileMoney">
                        Frais Mobile Money (%)
                    </label>
                    <input type="number" min="0" max="100" step="1" wire:model.defer="feesMobileMoney" id="feesMobileMoney"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('feesMobileMoney') ? ' border-red-500' : '' }} rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white">
                    <p class="text-xs text-gray-400 mt-1">
                        Un règlement sur le compte Mobile Money du producteur. Saisissez <b>1</b> pour 1 %.
                    </p>
                    @error('feesMobileMoney') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
                </div>

                {{-- Taux carte push --}}
                <div class="w-full md:w-1/2 px-3">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="feesPush">
                        Frais carte push (%)
                    </label>
                    <input type="number" min="0" max="100" step="1" wire:model.defer="feesPush" id="feesPush"
                        class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('feesPush') ? ' border-red-500' : '' }} rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white">
                    <p class="text-xs text-gray-400 mt-1">
                        Un règlement sur la carte push du producteur. Saisissez <b>20</b> pour 20 %.
                    </p>
                    @error('feesPush') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
                </div>
            </div>

            {{-- Mise en vigueur --}}
            <div class="w-full px-3 mb-2">
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" wire:model.defer="isActive" class="rounded border-gray-300">
                    <span>Mettre ce barème en vigueur</span>
                </label>
                <p class="text-xs text-gray-400 mt-1">
                    Le barème actuellement en vigueur bascule automatiquement dans l'historique.
                    Décoché, aucun frais ne sera affiché dans l'application mobile.
                </p>
            </div>
        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" wire:click="save" type="button">
                    {{ $editingId ? __('Enregistrer les modifications') : __('Enregistrer le barème') }}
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
