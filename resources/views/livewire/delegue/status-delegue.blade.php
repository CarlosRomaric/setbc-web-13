<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-3 border-b border-secondary-100 dark:border-secondary-700 justify-center"
        contentClasses="relative p-4"
        footerClasses="p-3 flex justify-center space-x-2"
    >
        <x-slot name="title" >
            <div class="flex items-center justify-center w-full h-full">
                <span class="items-center justify-center block px-3">
                    @if($status == 1)
                        Désactiver le délégué
                    @else
                        Activer le délégué
                    @endif
                </span>
            </div>
        </x-slot>

        <x-slot name="content">
            <div class="text-center">
                <div class="flex flex-col items-center">
                    <div class="mx-auto flex items-center justify-center h-16 w-16 rounded-full {{ $status == 1 ? 'bg-red-100' : 'bg-green-100' }} mb-4">
                        @if($status == 1)
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8 text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                            </svg>
                        @else
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8 text-green-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/>
                            </svg>
                        @endif
                    </div>

                    <p class="text-sm text-gray-600">
                        Voulez-vous {{ $status == 1 ? 'désactiver' : 'activer' }} le délégué : <br>
                        <strong class="text-gray-900">{{ $delegueName }}</strong> ?
                    </p>

                    @if($status == 1 && $soldeDelegue > 0)
                        <p class="p-2 mt-2 text-xs font-semibold text-red-600 rounded bg-red-50">
                            Solde actuel: {{ number_format($soldeDelegue, 0, ',', ' ') }} FCFA
                        </p>
                    @endif
                </div>
            </div>
        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:mr-3 sm:w-auto">
                <button class="inline-block px-6 py-2 mx-1 font-semibold text-white border border-gray-400 rounded-md shadow outline-none hover:bg-white-100 hover:text-gray-100 focus:shadow-outline "
                        style="background-color: #678635;"
                        wire:loading.attr="disabled"
                        wire:click="activeDelegue"
                        type="button">
                    <span wire:loading wire:target="activeDelegue" class="custom-loader">
                        Traitement en cours ...
                    </span>
                    <span wire:loading.remove>
                       {{ __('Oui') }}
                    </span>
                </button>
            </span>

            <span class="flex w-full rounded-md shadow-sm sm:w-auto">
                <button class="inline-block px-6 py-2 mx-1 font-semibold text-white border border-gray-400 rounded-md shadow outline-none bg-customPrimary-dark hover:bg-gray-100 hover:text-gray-800 focus:shadow-outline"
                        wire:click="$emit('closeModal')"
                        type="button">
                    {{ __('Non') }}
                </button>
            </span>
        </x-slot>
    </x-custom-modal>
</div>
