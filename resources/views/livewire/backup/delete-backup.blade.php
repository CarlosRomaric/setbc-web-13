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
                    Supprimer la sauvegarde
                </span>
            </div>
        </x-slot>

        <x-slot name="content">
            <div class="flex flex-col items-center text-center">
                <div class="relative flex items-center justify-center w-14 h-14 rounded-full bg-red-50 dark:bg-red-900/20 ring-8 ring-red-100/70 dark:ring-red-900/30 mb-4">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7 text-red-600 dark:text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                    </svg>
                </div>

                <p class="text-sm text-secondary-600 dark:text-secondary-300 leading-relaxed">
                    Êtes-vous sûr de vouloir supprimer cette sauvegarde ?
                </p>

                @if($backup)
                    <div class="w-full mt-4 px-4 py-3 rounded-md bg-secondary-50 dark:bg-secondary-800/50 border border-secondary-100 dark:border-secondary-700 text-left">
                        <div class="flex items-start mb-1">
                            <span class="text-xs font-medium text-secondary-500 dark:text-secondary-400 w-24">Fichier :</span>
                            <span class="text-xs font-semibold text-secondary-900 dark:text-white break-all">{{ $backup->filename }}</span>
                        </div>
                        @if($backup->label)
                            <div class="flex items-start mb-1">
                                <span class="text-xs font-medium text-secondary-500 dark:text-secondary-400 w-24">Libellé :</span>
                                <span class="text-xs text-secondary-800 dark:text-secondary-200">{{ $backup->label }}</span>
                            </div>
                        @endif
                        <div class="flex items-start">
                            <span class="text-xs font-medium text-secondary-500 dark:text-secondary-400 w-24">N° série :</span>
                            <span class="text-xs font-mono text-secondary-800 dark:text-secondary-200">{{ $backup->device_serial }}</span>
                        </div>
                    </div>

                    <p class="mt-4 text-xs text-red-600 dark:text-red-400 font-medium">
                        <i class="fa fa-info-circle mr-1"></i>
                        Cette action est irréversible.
                    </p>
                @else
                    <p class="mt-3 text-sm text-red-600 dark:text-red-400">
                        Sauvegarde introuvable.
                    </p>
                @endif
            </div>
        </x-slot>

        <x-slot name="buttons">
            @if($backup)
                <button
                    type="button"
                    wire:click="destroy"
                    wire:loading.attr="disabled"
                    wire:target="destroy"
                    class="inline-flex items-center justify-center min-w-[96px] px-5 py-2 rounded-md text-sm font-semibold text-white bg-red-600 hover:bg-red-700 shadow-sm transition-colors disabled:opacity-60 disabled:cursor-not-allowed"
                >
                    <span wire:loading wire:target="destroy" class="inline-flex items-center">
                        <svg class="w-4 h-4 mr-1.5 animate-spin" viewBox="0 0 24 24" fill="none">
                            <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" class="opacity-25"/>
                            <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="4" class="opacity-75"/>
                        </svg>
                        Suppression…
                    </span>
                    <span wire:loading.remove wire:target="destroy">{{ __('Oui, supprimer') }}</span>
                </button>
            @endif

            <button
                type="button"
                wire:click="$emit('closeModal')"
                wire:loading.attr="disabled"
                wire:target="destroy"
                class="inline-flex items-center justify-center min-w-[96px] px-5 py-2 rounded-md text-sm font-semibold text-secondary-700 dark:text-secondary-200 bg-white dark:bg-secondary-700 border border-secondary-200 dark:border-secondary-600 shadow-sm hover:bg-secondary-50 dark:hover:bg-secondary-600 transition-colors disabled:opacity-60 disabled:cursor-not-allowed"
            >
                {{ __('Annuler') }}
            </button>
        </x-slot>
    </x-custom-modal>
</div>
