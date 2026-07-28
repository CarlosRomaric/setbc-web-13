<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse"
    >
        <x-slot name="title">
            <span class="px-3">
                Numéros Mobile Money — {{ $farmer->civility }} {{ $farmer->lastname }} {{ $farmer->firstname }}
            </span>
        </x-slot>

        <x-slot name="content">
            {{-- Rappel de la règle : un seul numéro actif à la fois. --}}
            <p class="mb-4 text-sm text-gray-600">
                Un seul numéro peut être <span class="font-semibold text-green-700">actif</span> à la fois.
                Activer un numéro désactive automatiquement le précédent.
            </p>

            @if($numbers->isEmpty())
                <div class="p-6 text-center text-gray-500 border border-gray-200 rounded bg-gray-50">
                    Ce producteur n'a encore aucun numéro Mobile Money confirmé.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm border border-gray-200 rounded">
                        <thead class="bg-gray-100">
                            <tr>
                                <th class="px-3 py-2 text-left font-semibold text-gray-700">Numéro</th>
                                <th class="px-3 py-2 text-left font-semibold text-gray-700">Préfixe</th>
                                <th class="px-3 py-2 text-left font-semibold text-gray-700">Point de vente</th>
                                <th class="px-3 py-2 text-left font-semibold text-gray-700">Statut</th>
                                <th class="px-3 py-2 text-left font-semibold text-gray-700">Enregistré le</th>
                                <th class="px-3 py-2 text-right font-semibold text-gray-700">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($numbers as $number)
                                <tr class="border-t border-gray-200 {{ $number->isActive() ? 'bg-green-50' : '' }}">
                                    <td class="px-3 py-2 font-medium text-gray-800">{{ $number->phone }}</td>
                                    <td class="px-3 py-2 text-gray-600">{{ $number->receiver_prefix ?: '—' }}</td>
                                    <td class="px-3 py-2 text-gray-600">{{ $number->pos_id ?: '—' }}</td>
                                    <td class="px-3 py-2">
                                        @if($number->isActive())
                                            <span class="inline-block px-2 py-1 text-xs font-semibold text-green-800 bg-green-200 rounded-full">
                                                Actif
                                            </span>
                                        @else
                                            <span class="inline-block px-2 py-1 text-xs font-semibold text-gray-600 bg-gray-200 rounded-full">
                                                Inactif
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-gray-600">{{ $number->created_at }}</td>
                                    <td class="px-3 py-2 text-right">
                                        @if($number->isActive())
                                            <button
                                                type="button"
                                                wire:click="deactivate('{{ $number->id }}')"
                                                wire:loading.attr="disabled"
                                                class="px-3 py-1 text-xs font-semibold text-white bg-gray-500 rounded shadow hover:bg-gray-600"
                                            >
                                                Désactiver
                                            </button>
                                        @else
                                            <button
                                                type="button"
                                                wire:click="activate('{{ $number->id }}')"
                                                wire:loading.attr="disabled"
                                                class="px-3 py-1 text-xs font-semibold text-white rounded shadow"
                                                style="background-color: #678635;"
                                            >
                                                Activer
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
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
