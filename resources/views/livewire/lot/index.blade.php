<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent())
            <a onclick="Livewire.emit('openModal', 'lot.create-lot')" class="btn-primary">Commander scellés  <i class="fa fa-barcode" ></i></a>
        @else
            <!-- <a onclick="Livewire.emit('openModal', 'order.create-order')" class="btn-primary">Demande de scellés  <i class="fa fa-barcode" ></i></a> -->
        @endif
    </div>
    @livewire('lot.lot-table')
</div>
