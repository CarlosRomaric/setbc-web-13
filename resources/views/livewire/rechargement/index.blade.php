<div class="py-4">
	<div class="  pt-2 pb-4">
		<span style="font-size: 23px;">Solde: <b>{{format_amount($solde)}} <sup><small>FCFA</small></sup></b></span>
        <a onclick="{{route('backend.rechargements.index')}}" class="btn-primary" style="float:right">Demander rechargement <i class="fa fa-plus" ></i></a>
	</div>
    
    @livewire('rechargement.rechargement-table')
</div>
