@php
    $isDeactivation = $status == 1;
    $accentBg    = $isDeactivation ? 'bg-red-50 dark:bg-red-900/20' : 'bg-emerald-50 dark:bg-emerald-900/20';
    $accentRing  = $isDeactivation ? 'ring-red-100/70 dark:ring-red-900/30' : 'ring-emerald-100/70 dark:ring-emerald-900/30';
    $accentText  = $isDeactivation ? 'text-red-600 dark:text-red-400' : 'text-emerald-600 dark:text-emerald-400';
@endphp

<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="px-5 pt-5 pb-3 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative px-5 py-5"
        footerClasses="px-5 py-4 border-t border-secondary-100 dark:border-secondary-700 flex justify-center space-x-2"
    >
        <x-slot name="title">
            <div class="flex items-center justify-center w-full">
                <span class="text-base font-semibold tracking-tight text-secondary-900 dark:text-white">
                    {{ $isDeactivation ? 'Désactiver le délégué' : 'Activer le délégué' }}
                </span>
            </div>
        </x-slot>

        <x-slot name="content">
            <div class="flex flex-col items-center text-center">
                <div class="relative flex items-center justify-center w-14 h-14 rounded-full {{ $accentBg }} ring-8 {{ $accentRing }} mb-4">
                    @if($isDeactivation)
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7 {{ $accentText }}" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                        </svg>
                    @else
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7 {{ $accentText }}" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/>
                        </svg>
                    @endif
                </div>

                <p class="text-sm text-secondary-600 dark:text-secondary-300 leading-relaxed">
                    Voulez-vous {{ $isDeactivation ? 'désactiver' : 'activer' }} le délégué :
                </p>
                <p class="mt-1 text-sm font-semibold text-secondary-900 dark:text-white">
                    {{ $delegueName }} ?
                </p>

                @if($isDeactivation && $soldeDelegue > 0)
                    <div class="w-full mt-4 px-3 py-2 rounded-md bg-red-50 dark:bg-red-900/20 border border-red-100 dark:border-red-900/40">
                        <p class="text-xs font-semibold text-red-600 dark:text-red-300">
                            Solde actuel : {{ number_format($soldeDelegue, 0, ',', ' ') }} FCFA
                        </p>
                    </div>
                @endif
            </div>
        </x-slot>

        <x-slot name="buttons">
            <button
                type="button"
                wire:click="activeDelegue"
                wire:loading.attr="disabled"
                wire:target="activeDelegue"
                class="inline-flex items-center justify-center min-w-[96px] px-5 py-2 rounded-md text-sm font-semibold text-white shadow-sm transition-colors disabled:opacity-60 disabled:cursor-not-allowed"
                style="background-color: #678635;"
                onmouseover="this.style.backgroundColor='#506b27'"
                onmouseout="this.style.backgroundColor='#678635'"
            >
                <span wire:loading wire:target="activeDelegue" class="inline-flex items-center">
                    <svg class="w-4 h-4 mr-1.5 animate-spin" viewBox="0 0 24 24" fill="none">
                        <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" class="opacity-25"/>
                        <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="4" class="opacity-75"/>
                    </svg>
                    Traitement…
                </span>
                <span wire:loading.remove wire:target="activeDelegue">{{ __('Oui') }}</span>
            </button>

            <button
                type="button"
                wire:click="$emit('closeModal')"
                wire:loading.attr="disabled"
                wire:target="activeDelegue"
                class="inline-flex items-center justify-center min-w-[96px] px-5 py-2 rounded-md text-sm font-semibold text-secondary-700 dark:text-secondary-200 bg-white dark:bg-secondary-700 border border-secondary-200 dark:border-secondary-600 shadow-sm hover:bg-secondary-50 dark:hover:bg-secondary-600 transition-colors disabled:opacity-60 disabled:cursor-not-allowed"
            >
                {{ __('Non') }}
            </button>
        </x-slot>
    </x-custom-modal>
</div>
