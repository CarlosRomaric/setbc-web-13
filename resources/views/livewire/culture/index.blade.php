<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @canany(['SPECULATION AJOUT'])
        <a onclick="Livewire.emit('openModal', 'culture.create-culture')" class="btn-primary">Ajouter une spéculation</a>
        @endcanany
    </div>
    @livewire('culture.culture-table')
</div>
