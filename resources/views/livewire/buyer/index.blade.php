<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @canany(['ACHETEUR AJOUT'])
        <a onclick="Livewire.emit('openModal', 'buyer.create-buyer')" class="btn-primary">Ajouter un acheteur  <i class="fa fa-plus" ></i></a>
        @endcanany
    </div>
    @livewire('buyer.buyer-table')
</div>
