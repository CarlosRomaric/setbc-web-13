<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">{{ __('Fiche producteur KO') }}</span>
        </x-slot>

        <x-slot name="content">
            <div class="grid gap-4 sm:grid-cols-1 sm:gap-6">
                <div class="py-2">
                    @if ($farmer && $farmer->picture)
                        <img class="w-24 h-30" src='{{ asset("storage/{$farmer->picture}") }}' alt="Photo du producteur">
                    @endif
                    <div class="flex flex-col bg-white p-2 border-b border-t">
                        @if ($farmer && $farmer->agribusiness_id)
                            <div class="text-md font-bold">COOPERATIVE</div>
                            <div class="text-md">{{ $farmer->agribusiness ? $farmer->agribusiness->sigle : "" }}</div>
                        @endif
                        @if ($farmer && $farmer->buyer_id)
                            <div class="text-md font-bold">ACHETEUR</div>
                            <div class="text-md">{{ $farmer && $farmer->buyer ? ($farmer->buyer->name ?: "{$farmer->buyer->lastname} {$farmer->buyer->firstname}") : "" }}</div>
                        @endif
                    </div>
                    <div class="flex flex-col bg-gray-100 p-2 border-b">
                        <h1 class="text-md font-bold">Matricule</h1>
                        <h1 class="text-md">{{ $farmer ? $farmer->identifier : "" }}</h1>
                    </div>
                    <div class="flex flex-col bg-white p-2 border-b">
                        <h1 class="text-md font-bold">Nom et prénoms</h1>
                        <h1 class="text-md">{{ $farmer ? "{$farmer->civility}. {$farmer->lastname} {$farmer->firstname}" : "" }}</h1>
                    </div>
                    <div class="flex flex-col bg-gray-100 p-2 border-b">
                        <h1 class="text-md font-bold">Contact</h1>
                        <h1 class="text-md">{{ $farmer ? $farmer->phone : "" }}</h1>
                    </div>
                    <div class="flex flex-col bg-white p-2 border-b">
                        <h1 class="text-md font-bold">Autre numéro / Ancien numéro</h1>
                        <h1 class="text-md">{{ $farmer ? "{$farmer->other_phone} / {$farmer->older_phone}" : "" }}</h1>
                    </div>
                    <div class="flex flex-col bg-gray-100 p-2 border-b">
                        <h1 class="text-md font-bold">Date et lieu de naissance</h1>
                        <h1 class="text-md">{{ $farmer ? custom_date($farmer->birthday)." à {$farmer->birth_place}" : "" }}</h1>
                    </div>
                    <div class="flex flex-col bg-white p-2 border-b">
                        <h1 class="text-md font-bold">Délégation / Département</h1>
                        <h1 class="text-md">{{ $farmer ? "{$farmer->delegation} / {$farmer->departement}" : "" }}</h1>
                    </div>
                    <div class="flex flex-col bg-gray-100 p-2 border-b">
                        <h1 class="text-md font-bold">Sous préfecture / Résidence</h1>
                        <h1 class="text-md">{{ $farmer ? "{$farmer->sub_prefecture} / {$farmer->residence}" : "" }}</h1>
                    </div>
                </div>
            </div>
        </x-slot>

        <x-slot name="buttons">
            <span class="flex w-full rounded-md shadow-sm sm:ml-3 sm:w-auto">
                <button class="btn-primary" wire:click="showMoveConfirmDialog" type="button">
                    {{ __('Déplacer vers les producteurs') }}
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

