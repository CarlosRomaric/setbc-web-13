<div class="flex flex-col">
	<div class="text-md">
		<!-- {{ $row->type }} -->
		@if($row->origin=="ONLINE")
			EN LIGNE
		@else
			HORS LIGNE
		@endif
	</div>
	{{--
	    Deux IMPAYE qui ne se ressemblent pas :
	    - ECHEC : Push a refuse le paiement, le delegue doit relancer (rouge).
	    - EN VERIFICATION : Push n'a pas repondu, le producteur a peut-etre ete paye,
	      la relance est bloquee jusqu'a la reconciliation (orange). Ce n'est pas un echec.
	--}}
	@if($row->status == 'IMPAYE' && $row->paiementEnVerification())
		<div class="text-md font-semibold text-amber-600" title="Push n'a pas encore confirme le depot : relance bloquee, mise a jour automatique.">EN VERIFICATION PUSH</div>
	@elseif($row->status == 'IMPAYE')
		<div class="text-md font-semibold text-red-600" title="Push a refuse le paiement : a relancer depuis le mobile.">ECHEC - A RELANCER</div>
	@else
		<div class="text-md text-green-600">PAYE</div>
	@endif
</div>
