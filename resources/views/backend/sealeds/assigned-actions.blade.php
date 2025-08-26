@if($row->sealed->statut !== 'USED')
    <button 
        onclick="if(confirm('Êtes-vous sûr de vouloir retirer ce scellé de la coopérative ?')) { Livewire.emit('removeSealed', '{{ $row->id }}'); }"
        class="btn btn-danger btn-sm"
        title="Retirer ce scellé">
        <i class="fas fa-trash"></i>
    </button>
@else
    <span class="text-muted" title="Ce scellé a déjà été utilisé et ne peut pas être retiré">
        <i class="fas fa-lock"></i>
    </span>
@endif