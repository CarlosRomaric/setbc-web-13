<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @canany(['MAGASINIER AJOUT'])
        <a onclick="Livewire.emit('openModal', 'magasinier.create-magasinier')" class="btn-primary">Ajouter un magasinier <i class="fa fa-plus" ></i></a>
        @endcanany
    </div>
    @livewire('magasinier.magasinier-table')
</div>
