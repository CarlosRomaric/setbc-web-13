<div class="mx-auto max-w-sm z-50">
    <x-custom-modal
        formAction="false"
        headerClasses="p-3 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4"
        footerClasses="p-3 flex justify-center space-x-2"
    >
        <x-slot name="title">
            <span class="px-3">
                @if($status == 1)
                    Désactiver le délégué
                @else
                    Activer le délégué
                @endif
            </span>
        </x-slot>

        <x-slot name="content">
            <div class="text-center"> <!-- Centrer le texte pour l'effet popup -->
                <div class="flex flex-col items-center">
                   <!-- Icône de Cadenas style Popup -->
                    <div class="mx-auto flex items-center justify-center h-16 w-16 rounded-full {{ $status == 1 ? 'bg-red-100' : 'bg-green-100' }} mb-4">
                        @if($status == 1)
                            <!-- Cadenas Fermé (Désactivation) -->
                            <svg xmlns="http://www.w3.org" class="h-8 w-8 text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                        @else
                            <!-- Cadenas Ouvert (Activation) -->
                            <svg xmlns="http://www.w3.org" class="h-8 w-8 text-green-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z" />
                            </svg>
                        @endif
                    </div>

                    <p class="text-sm text-gray-600">
                        Voulez-vous {{ $status == 1 ? 'désactiver' : 'activer' }} le délégué : <br>
                        <strong class="text-gray-900">{{ $delegueName }}</strong> ?
                    </p>

                    @if($status == 1 && $soldeDelegue > 0)
                        <p class="mt-2 text-xs font-semibold text-red-600 bg-red-50 p-2 rounded">
                            Solde actuel: {{ number_format($soldeDelegue, 0, ',', ' ') }} FCFA
                        </p>
                    @endif
                </div>
            </div>
        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1 btn-green"
                        wire:loading.attr="disabled"
                        wire:click="activeDelegue"
                        type="button">
                    <span wire:loading wire:target="activeDelegue" class="custom-loader">
                        Traitement en cours ...
                    </span>
                    <span wire:loading.remove>
                        {{-- @if($status == 1)
                            Oui, Confirmer la désactivation
                        @else
                            Oui, Confirmer l'activation
                        @endif --}}
                        Oui
                    </span>
                </button>
            </span>

            <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto">
                <button class="btn-primary inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1"
                        wire:click="$emit('closeModal')"
                        type="button">
                    {{ __('Non') }}
                </button>
            </span>
        </x-slot>
    </x-custom-modal>
</div>
