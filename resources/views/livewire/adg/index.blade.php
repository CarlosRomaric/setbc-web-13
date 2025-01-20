<div class="py-4">
    @can('ADG AJOUT')
    <div class="flex justify-end pt-2 pb-4">
        <a onclick="Livewire.emit('openModal', 'adg.create-adg')" class="btn-primary">Ajouter un gestionnaire de chargement  <i class="fa fa-plus" ></i></a>
    </div>
    @endcan
    @livewire('adg.adg-table')
</div>