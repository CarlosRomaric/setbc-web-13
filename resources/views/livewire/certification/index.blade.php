<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @canany(['CERTIFICATION AJOUT'])
        <a onclick="Livewire.emit('openModal', 'certification.create-certification')" class="btn-primary">Ajouter une certification</a>
        @endcanany
    </div>
    @livewire('certification.certification-table')
</div>
