<div class="flex flex-col">
	<div class="font-bold uppercase">
    @if ($row->origin=="ONLINE")
      EN LIGNE
      @else
       Hors ligne
    @endif

    </div>

    @switch($row->status)
        @case('PAYE')
                <div class="font-bold text-green-600 uppercase">
                    PAIEMENT EFFECTUÉ
                </div>
            @if(!empty($row->depotventes->toArray()))

                <div class="font-bold text-yellow-600 uppercase">
                    DEPOT VENTE
                </div>
            @else
                <div class="font-bold text-blue-600 uppercase">
                    VENTE DIRECTE
                </div>
            @endif
        @break

        @case('IMPAYE')

            @if(!empty($row->depotventes->toArray()))
                <div class="font-bold text-red-600 uppercase">
                    PAIEMENT NON EFFECTUÉ
                </div>

                <div class="font-bold text-yellow-600 uppercase">
                    DEPOT VENTE
                </div>
            @endif
            @if($row->paiementEnVerification())
                {{-- Push n'a pas repondu : ni paye ni echoue, relance bloquee. Orange, pas rouge. --}}
                <div class="font-bold text-amber-600 uppercase" title="Push n'a pas encore confirme le depot : relance bloquee, mise a jour automatique.">
                    PAIEMENT EN VERIFICATION PUSH
                </div>
                <div class="font-bold text-blue-600 uppercase">
                    VENTE DIRECTE
                </div>
            @elseif(!empty($row->paiementFaileds->toArray()))
                <div class="font-bold text-red-600 uppercase">
                    PAIEMENT EN ATTENTE
                </div>
                <div class="font-bold text-blue-600 uppercase">
                    VENTE DIRECTE
                </div>
            @else
                <div class="font-bold text-red-600 uppercase">
                    PAIEMENT EN ATTENTE
                </div>
                <div class="font-bold text-blue-600 uppercase">
                    VENTE DIRECTE
                </div>
            @endif
        @break

        @case(NULL)

            @if(!empty($row->depotventes->toArray()))
                <div class="font-bold text-red-600 uppercase">
                    PAIEMENT NON EFFECTUÉ
                </div>

                <div class="font-bold text-yellow-600 uppercase">
                    DEPOT VENTE
                </div>
            @endif

        @break

        @default

    @endswitch
</div>
