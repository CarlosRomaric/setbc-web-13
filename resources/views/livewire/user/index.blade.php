<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @if((isset($userCount) && $userCount <= 4 ) && isset(auth()->user()->agribusiness_id) )
                @canany(['USER AJOUT'])
                    <a onclick="Livewire.emit('openModal', 'user.create-user')" class="btn-primary">Ajouter un utilisateur <i class='fa fa-plus' ></i></a>
                @endcanany
                
            @else
                <!-- @canany(['USER AJOUT'])
                <a onclick="Livewire.emit('openModal', 'user.create-user')" class="btn-primary">Ajouter un utilisateur <i class='fa fa-plus' ></i></a>
                @endcanany -->
        @endif
    </div>
    @livewire('user.user-table')
</div>
