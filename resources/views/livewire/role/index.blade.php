<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @canany(['ROLE AJOUT'])
        <a onclick="Livewire.emit('openModal', 'role.create-role')" class="btn-primary">Nouveau</a>
        @endcanany
    </div>
    @livewire('role.role-table')
</div>
