<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        

        @if(auth()->user()->type=="COOPERATIVE")
            @if(isset($userCount) && $userCount < 5)
            
                @canany(['USER AJOUT'])
                   
                    <a onclick="Livewire.emit('openModal', 'user.create-user')" class="btn-primary ml-5">Ajouter un utilisateur <i class='fa fa-plus' ></i></a>
                @endcanany
                @else
               
            @endif
        @else
                @canany(['USER AJOUT'])
                    <a onclick="Livewire.emit('openModal', 'user.create-user')" class="btn-primary">Ajouter un utilisateur <i class='fa fa-plus' ></i></a>
                @endcanany
        @endif
      
        
    </div>
    <div class=" mb-8">
    @if(auth()->user()->type=="COOPERATIVE")
            @if(isset($userCount) && $userCount < 5)
            <span class="font-semibold mb-8 ">
                    NB: il vous reste {{ (4 - $userCount) }} Superviseurs à créer
            </span>
            @else
             <span class="font-semibold mb-8">
                 NB: Vous avez atteint la limite de Superviseurs à créer
             </span>
            @endif
       
    @endif
    </div>
    @livewire('user.user-table')
</div>
