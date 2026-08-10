<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @canany(['PRODUCTEUR AJOUT'])
        <a onclick="Livewire.emit('openModal', 'farmer.create-farmer')" class="btn-primary">Ajouter un producteur  <i class="fa fa-plus" ></i></a>
        @endcanany
    </div>
    {{--
        La recherche multicritère, à la place de la case de recherche du tableau
        (FarmerTable::$showSearch = false). Même dispositif que l'historique des
        achats — voir backend/purchase/index.blade.php.
    --}}
    @livewire('farmer.advanced-farmer-filter')

    @livewire('farmer.farmer-table')
</div>
