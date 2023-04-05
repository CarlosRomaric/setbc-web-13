<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @canany(['PERMISSION AJOUT'])
        <a onclick="Livewire.emit('openModal', 'permission.create-permission')" class="btn-primary">Nouveau</a>
        @endcanany
    </div>
    @livewire('permission.permission-table')
</div>
