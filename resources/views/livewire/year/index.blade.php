<div class="py-4">
    <div class="flex justify-end pt-2 pb-4">
        @canany(['CAMPAGNE AJOUT'])
            <a onclick="popup_year()" class="btn-primary">Nouvelle Campagne <i class="fa fa-plus"> </i> </a>
        @endcanany

        @livewire('year.year-exporter')

      
       
    </div>
    @livewire('year.year-table')
</div>
