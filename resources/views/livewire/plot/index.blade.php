<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @canany(['PARCELLE AJOUT'])
        <a onclick="Livewire.emit('openModal', 'plot.create-plot')" class="btn-primary">Ajouter une parcelle <i class='fa fa-plus' ></i></a>
        @endcanany
    </div>
    @livewire('plot.plot-table')
</div>
