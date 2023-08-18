<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">

        @canany(['DELEGUE AJOUT'])
            
            <a onclick="Livewire.emit('openModal', 'delegue.create-delegue')" class="btn-primary">Ajouter un délégué  <i class="fa fa-plus" ></i></a>
        @endcanany
        <!-- @canany(['DELEGUE DEMANDE CREATION'])
            <a onclick="Livewire.emit('openModal', 'delegue-save.create-delegue-save')" class="btn-primary">Demande de création de délégué  <i class="fa fa-plus" ></i></a>
        @endcanany -->
    </div>
    @livewire('delegue.delegue-table')
</div>
