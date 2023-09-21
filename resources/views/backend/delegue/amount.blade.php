<div class="">
    @if(strtolower($row->libelle) == 'credit' ||strtolower($row->libelle) == 'operation de rechargement')
        {{ format_amount((float)$row->amount).' FCFA' }} <b class="bg-green-500 mx-3 text-gray-100 rounded px-5">+</b>
    @else
        {{ format_amount((float)$row->amount).' FCFA' }} <b class="bg-red-500 mx-3 text-gray-100 rounded px-5">-</b>
    @endif
</div>