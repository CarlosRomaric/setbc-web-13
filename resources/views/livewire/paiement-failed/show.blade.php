<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            @if($paiementFailed && $paiementFailed->isPendingVerification())
                <span class="text-amber-600">{{ __('Paiement en verification chez Push') }}</span>
            @else
                <span>{{ __('Raison de l\'echec') }}</span>
            @endif
        </x-slot>

        <x-slot name="content">
            <div class="grid gap-4 sm:grid-cols-2 sm:gap-6">
                <div class="w-full col-span-2 px-3 mb-6 md:mb-0">
                    @if($paiementFailed && $paiementFailed->isPendingVerification())
                        <div class="p-3 mb-3 text-sm text-amber-800 rounded-lg bg-amber-50">
                            <strong>Ce paiement n'est pas un echec.</strong> Push n'a pas encore dit si le depot
                            a abouti : le producteur a peut-etre deja ete paye. La relance est bloquee ; le
                            paiement sera confirme ou libere automatiquement
                            @if($paiementFailed->verification_checked_at)
                                (derniere verification : {{ $paiementFailed->verification_checked_at->format('d/m/Y H:i') }}).
                            @else
                                (premiere verification dans les minutes qui viennent).
                            @endif
                        </div>
                    @endif
                    <p class="text-center">
                    	{{ $paiementFailed->reason ?? 'Null' }}
                    </p>
                </div>
            </div>
        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full mt-3 rounded-md shadow-sm sm:mt-0 sm:w-auto">
                <button class="btn-cancel" wire:click="$emit('closeModal')" type="button">
                {{ __('Annuler') }}
                </button>
            </span>
        </x-slot>

    </x-custom-modal>
</div>
