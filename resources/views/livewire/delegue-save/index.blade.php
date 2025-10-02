<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @canany(['DELEGUE DEMANDE CREATION'])
         @if(auth()->user()->agribusiness && str_starts_with(auth()->user()->agribusiness->reference ?? '', 'SC'))
            <a onclick="Livewire.emit('openModal', 'delegue-save.create-delegue-save')" class="btn-primary">Demande de création de délégué  <i class="fa fa-plus" ></i></a>
            @else
            <a onclick="Livewire.emit('openModal', 'delegue-save.create-delegue-save')" class="btn-primary">Demande de création de pisteur  <i class="fa fa-plus" ></i></a>
         @endif
        @endcanany
    </div>
    @livewire('delegue-save.delegue-save-table')
</div>
