<div class="grid grid-cols-1 md:grid-cols-2 gap-4 row">
    @if(strtolower($row->libelle) == 'credit' ||strtolower($row->libelle) == 'operation de rechargement')
        <div class="col col-md-6">{{ format_amount((float)$row->amount).' FCFA' }} </div>
        <div class="col col-md-6"><b class="bg-green-500 mx-3 text-gray-100 rounded px-5">+</b></div>
       
    @else
    <div class="col col-md-6">{{ format_amount((float)$row->amount).' FCFA' }} </div>
        <div class="col col-md-6"><b class="bg-red-500 mx-3 text-gray-100 rounded px-5">-</b></div>
    @endif
</div>