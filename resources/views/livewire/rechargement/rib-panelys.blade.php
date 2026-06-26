<div class="z-50 w-full modal-lg">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <div class="flex items-center gap-2 px-3">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                </svg>
                <span>{{ __('Obtenir le RIB d\'une Banque') }}</span>
            </div>
        </x-slot>

        <x-slot name="content">
            <div class="px-3 py-2 space-y-5">

                {{-- Sélection banque --}}
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        Sélectionnez votre banque <span class="text-red-500">*</span>
                    </label>
                    <select wire:change="updateChoiceBank($event.target.value)"
                        class="block w-full bg-gray-100 text-gray-700 border rounded py-2 px-4 leading-tight focus:outline-none focus:bg-white">
                        <option value="">-- Choisissez une banque --</option>
                        @foreach ($banks as $bank)
                            <option value="{{ $bank->name }}" {{ $rib === $bank->name ? 'selected' : '' }}>
                                {{ $bank->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Loading --}}
                <div wire:loading wire:target="updateChoiceBank"
                    class="flex items-center justify-center gap-3 py-6 text-gray-500">
                    <svg class="animate-spin h-6 w-6 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                    </svg>
                    <span class="text-sm">Chargement en cours…</span>
                </div>

                {{-- Résultat --}}
                @php
                    $ribFiles = [
                        'SGCI'    => 'docs/RIB_CC_PANELYS_SGCI.pdf',
                        'NSIA'    => 'docs/RIB_CPTE_PANELYS_NSIA.pdf',
                        'ECOBANK' => 'docs/RIB_CC_PANELYS_ECOBANK.pdf',
                        'BNI'     => 'docs/RIB_CC_PANELYS_BNI.pdf',
                        'BACI'    => 'docs/RIB_CC_PANELYS_BACI.pdf',
                    ];
                @endphp

                @if(!empty($rib) && trim($rib) !== '')
                    <div wire:loading.remove wire:target="updateChoiceBank">
                        @if(isset($ribFiles[$rib]))
                            <div class="flex items-center justify-between gap-4 rounded-xl border border-green-200 bg-green-50 p-4">
                                <div class="flex items-center gap-3">
                                    <div class="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-full bg-green-100">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-green-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                        </svg>
                                    </div>
                                    <div>
                                        <p class="text-sm font-semibold text-gray-800">RIB {{ $rib }}</p>
                                        <p class="text-xs text-gray-500">Document PDF disponible au téléchargement</p>
                                    </div>
                                </div>
                                <a href="{{ asset($ribFiles[$rib]) }}" target="_blank"
                                    class="btn-primary inline-flex items-center gap-2">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                    </svg>
                                    Télécharger
                                </a>
                            </div>
                        @else
                            <div class="flex items-center gap-3 rounded-xl border border-yellow-200 bg-yellow-50 p-4 text-sm text-yellow-700">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0 text-yellow-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                                </svg>
                                Le RIB pour <strong class="mx-1">{{ $rib }}</strong> n'est pas disponible pour le moment.
                            </div>
                        @endif
                    </div>
                @endif

            </div>
        </x-slot>

        <x-slot name="buttons">
            <span class="mt-3 flex w-full rounded-md shadow-sm sm:mt-0 sm:w-auto">
                <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                    {{ __('Fermer') }}
                </button>
            </span>
        </x-slot>

    </x-custom-modal>
</div>
