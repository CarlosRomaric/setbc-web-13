<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @canany(['CHARGEMENT AJOUT'])
            <a onclick="Livewire.emit('openModal', 'chargement.create-chargement')" class="btn-primary">Nouveau chargement  <i class="fa fa-plus" ></i></a>
        @endcanany
    </div>
    
    @livewire('chargement.dropdown-status-component')
    @livewire('chargement.chargement-table')
</div>
