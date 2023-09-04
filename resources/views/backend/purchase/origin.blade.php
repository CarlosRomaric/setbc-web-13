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
       
      @if(isset($row->depotventes->count()))
          @foreach ($row->depotventes as $dp)
             @if($dp->purchase->id == $row->id)
             <div class="uppercase text-red-600 font-bold">
              DEPOT-VENTE
             </div>
             @endif
          @endforeach
       
      @endif
    @endif
</div>