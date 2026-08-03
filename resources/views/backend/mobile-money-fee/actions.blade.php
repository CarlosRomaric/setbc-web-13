{{-- Les actions d'une ligne : éditer (popup), désactiver/activer, supprimer. --}}
<div class="flex flex-row justify-center">
    {{-- Éditer : rouvre le MÊME popup que « Ajouter », pré-rempli avec la règle. --}}
    <a href="#" class="flex items-center text-center my-2 mx-1"
       onclick="Livewire.emit('openModal', 'mobile-money-fee.create-mobile-money-fee', {{ json_encode(['feeId' => $row->id]) }})">
        <span class="btn-green inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">
            Éditer <i class="fa fa-edit" aria-hidden="true"></i>
        </span>
    </a>

    {{-- Désactiver / Activer : retire la règle de la grille sans la perdre. --}}
    <a href="#" class="flex items-center text-center my-2 mx-1" wire:click.prevent="toggleActive('{{ $row->id }}')">
        <span class="btn-primary mx-1">
            {{ $row->is_active ? 'Désactiver' : 'Activer' }}
            <i class="fa {{ $row->is_active ? 'fa-eye-slash' : 'fa-eye' }}" aria-hidden="true"></i>
        </span>
    </a>

    {{-- Supprimer : ouvre une confirmation avant la suppression réelle. --}}
    <a href="#" class="flex items-center text-center my-2 mx-1" wire:click.prevent="askDelete('{{ $row->id }}')">
        <span class="inline-block bg-red-600 hover:bg-red-700 text-white font-semibold py-2 px-4 border border-red-600 outline-none focus:shadow-outline rounded shadow mx-1">
            Supprimer <i class="fa fa-trash" aria-hidden="true"></i>
        </span>
    </a>
</div>
