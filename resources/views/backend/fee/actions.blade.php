{{-- Les actions d'une ligne : éditer (popup), mettre en vigueur / retirer, supprimer. --}}
<div class="flex flex-row justify-center">
    {{-- Éditer : rouvre le MÊME popup que « Nouveau barème », pré-rempli. --}}
    <a href="#" class="flex items-center text-center my-2 mx-1"
       onclick="Livewire.emit('openModal', 'fee.create-fee', {{ json_encode(['feeId' => $row->id]) }})">
        <span class="btn-green inline-block bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">
            Éditer <i class="fa fa-edit" aria-hidden="true"></i>
        </span>
    </a>

    {{-- Mettre en vigueur / Retirer.
         Mettre en vigueur bascule automatiquement le barème précédent : il ne peut
         y en avoir qu'un seul à la fois (voir Fee::activate()). --}}
    @if ($row->is_active)
        <a href="#" class="flex items-center text-center my-2 mx-1" wire:click.prevent="deactivate('{{ $row->id }}')">
            <span class="btn-primary mx-1">
                Retirer <i class="fa fa-eye-slash" aria-hidden="true"></i>
            </span>
        </a>
    @else
        <a href="#" class="flex items-center text-center my-2 mx-1" wire:click.prevent="activate('{{ $row->id }}')">
            <span class="btn-primary mx-1">
                Mettre en vigueur <i class="fa fa-check" aria-hidden="true"></i>
            </span>
        </a>
    @endif

    {{-- Supprimer : ouvre une confirmation avant la suppression réelle. --}}
    <a href="#" class="flex items-center text-center my-2 mx-1" wire:click.prevent="askDelete('{{ $row->id }}')">
        <span class="inline-block bg-red-600 hover:bg-red-700 text-white font-semibold py-2 px-4 border border-red-600 outline-none focus:shadow-outline rounded shadow mx-1">
            Supprimer <i class="fa fa-trash" aria-hidden="true"></i>
        </span>
    </a>
</div>
