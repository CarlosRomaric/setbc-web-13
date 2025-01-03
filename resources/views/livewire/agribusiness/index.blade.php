<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @canany(['COOPERATIVE AJOUT'])
        <a onclick="Livewire.emit('openModal', 'agribusiness.create-agribusiness')" class="btn-primary">Ajouter une coopérative <i class="fa fa-plus"> </i> </a>
        @endcanany
    </div>
    @livewire('agribusiness.agribusiness-table',['delegationCoop'=>$delegationCoop])
</div>
