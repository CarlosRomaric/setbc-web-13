<div class="flex flex-col">
	<div class="uppercase font-bold">
    @if ($row->origin=="ONLINE")
      EN LIGNE
      @else
       Hors ligne
    @endif
		
    </div>
    @if($row->status == 'PAYE')
        <div class="uppercase text-green-600 font-bold">
        PAIEMENT EFFECTUÉ
        </div>
    @elseif(!empty($row->depotventes->toArray()))
        @if($row->depotventes->first()->status == 1)
        <div class="uppercase text-green-600 font-bold">
        PAIEMENT EFFECTUÉ
        </div>
        @else
        <div class="uppercase text-red-600 font-bold">
        DEPOT VENTE
        </div>
        @endif
    @else
        <div class="uppercase text-red-600 font-bold">
        PAIEMENT EN ATTENTE
        </div>
    @endif
</div>