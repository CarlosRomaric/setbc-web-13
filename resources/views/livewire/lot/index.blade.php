<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent())
            <a onclick="Livewire.emit('openModal', 'lot.create-lot')" class="btn-primary">Commander scellés  <i class="fa fa-barcode" ></i></a>
        @else
            <!-- <a onclick="Livewire.emit('openModal', 'order.create-order')" class="btn-primary">Demande de scellés  <i class="fa fa-barcode" ></i></a> -->
        @endif
    </div>
    @if(auth()->user()->isAgribusinessAdmin() || auth()->user()->isAgribusinessAdminSupervieur())
    <div class="max-w-7xl my-5">
        <label for="">Selectionnez le statut pour afficher la liste des scellés</label>
        <select wire:model="selectedStatus"  class="form-control my-4 block w-80 bg-gray-100 text-gray-700 border rounded py-3 px-4 mb-1" wire:onchange=updatedSelectedStatus($event.target.value)>
            <option value="tout">Tout</option>
            <option value="chargé">Chargé</option>
            <option value="non chargé">Non Chargé</option>
        </select>
    </div>
    @endif
    @livewire('lot.lot-table')
</div>
