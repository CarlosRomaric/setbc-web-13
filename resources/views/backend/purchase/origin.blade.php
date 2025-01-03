<div class="flex flex-col">
	<div class="uppercase font-bold">
    @if ($row->origin=="ONLINE")
      EN LIGNE
      @else
       Hors ligne
    @endif
	
    </div>

   
   
    @switch($row->status)
        @case('PAYE')
                <div class="uppercase text-green-600 font-bold">
                    PAIEMENT EFFECTUÉ
                </div>
            @if(!empty($row->depotventes->toArray()))
               
                <div class="uppercase text-yellow-600 font-bold">
                    DEPOT VENTE
                </div>
            @else
                <div class="uppercase text-blue-600 font-bold">
                    VENTE DIRECTE
                </div>
            @endif
        @break

        @case('IMPAYE')
            <div class="uppercase text-red-600 font-bold">
                PAIEMENT EN ATTENTE
            </div>
            @if(!empty($row->depotventes->toArray()))
                <div class="uppercase text-yellow-600 font-bold">
                    DEPOT VENTE
                </div>
            @else
                <div class="uppercase text-blue-600 font-bold">
                    VENTE DIRECTE
                </div>
            @endif
        @break

        @case(NULL)
            <div class="uppercase text-red-600 font-bold">
                PAIEMENT EN ATTENTE
            </div>
            
            <div class="uppercase text-yellow-600 font-bold">
                DEPOT VENTE
            </div>
            
        @break
    
        @default
            
    @endswitch
</div>