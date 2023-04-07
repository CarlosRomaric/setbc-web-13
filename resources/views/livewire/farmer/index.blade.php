<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @canany(['PRODUCTEUR AJOUT'])
        <a onclick="Livewire.emit('openModal', 'farmer.create-farmer')" class="btn-primary">Ajouter un producteur  <i class="fa fa-plus" ></i></a>
        @endcanany
    </div>
    @livewire('farmer.farmer-table')
</div>
