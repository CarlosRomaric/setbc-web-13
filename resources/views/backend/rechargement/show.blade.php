@extends('backend.layouts.app')
@section('section-title') 
    <b class="uppercase">Historique des demandes (Banque)</b>
@endsection
@section('content')
	<div class="py-5">
		<div class="d-flex pt-2 pb-4" style="float:right">
			<a onclick="Livewire.emit('openModal', 'rechargement.rib-panelys')" class="btn-primary me-2 mx-2">Obtenir un RIB <i class="fa fa-plus"></i></a>
			<a onclick="Livewire.emit('openModal', 'rechargement.create-rechargement')" class="btn-primary">Demander rechargement <i class="fa fa-plus"></i></a>
		</div>
		

	
		@livewire('rechargement.dropdown-status-component')
		
    	@livewire('rechargement.rechargement-table')
	</div>
@endsection
