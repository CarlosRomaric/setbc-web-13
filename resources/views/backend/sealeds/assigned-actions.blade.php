<button
    onclick="if(confirm('Êtes-vous sûr de vouloir retirer cette plage de scellés de la coopérative ?')) { Livewire.emit('removeSealed', '{{ $row->id }}'); }"
    class="btn btn-danger btn-sm"
    title="Retirer cette plage de scellés">
    <i class="fas fa-trash"></i>
</button>