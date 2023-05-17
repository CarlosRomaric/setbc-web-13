<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        

        @if(auth()->user()->type=="COOPERATIVE")
            @if(isset($userCount) && $userCount < 5)
            
                @canany(['USER AJOUT'])
                    <a href="#" class="btn-primary mr-5">{{ $userCount }}</a>
                    <a onclick="Livewire.emit('openModal', 'user.create-user')" class="btn-primary">Ajouter un utilisateur <i class='fa fa-plus' ></i></a>
                @endcanany
                @else

            @endif
        @else
                @canany(['USER AJOUT'])
                    <a onclick="Livewire.emit('openModal', 'user.create-user')" class="btn-primary">Ajouter un utilisateur <i class='fa fa-plus' ></i></a>
                @endcanany
        @endif
      
        
    </div>
    @livewire('user.user-table')
</div>
