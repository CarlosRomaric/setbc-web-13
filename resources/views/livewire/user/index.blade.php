<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @canany(['USER AJOUT'])
        <a onclick="Livewire.emit('openModal', 'user.create-user')" class="btn-primary">Ajouter un utilisateur <i class='fa fa-plus' ></i></a>
        @endcanany
    </div>
    @livewire('user.user-table')
</div>
