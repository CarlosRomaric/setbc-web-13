<div class="flex flex-col">
	<div class="uppercase font-bold">
		{{ $row->origin }}
    </div>
    @if($row->status == 'PAYE')
    <div class="uppercase text-green-600 font-bold">
		PAIEMENT EFFECTUÉ
    </div>
    @else
    <div class="uppercase text-red-600 font-bold">
		PAIEMENT EN ATTENTE
    </div>
    @endif
</div>