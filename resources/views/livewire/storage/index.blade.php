<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @canany(['MAGASIN AJOUT'])
        <a onclick="Livewire.emit('openModal', 'storage.create-storage')" class="btn-primary">Ajouter un magasin  <i class="fa fa-plus" ></i></a>
        @endcanany
    </div>
    @livewire('storage.storage-table')
</div>
