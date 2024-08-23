@extends('backend.layouts.app')
@section('section-title') 
    <b class="uppercase">Historique des demandes (Banque)</b>
@endsection
@section('content')
	<div class="py-4">
		<div class="  pt-2 pb-4">
        	<!-- <a href="{{route('backend.rechargements.index')}}" class="btn-primary" style="float:right">Demander rechargement <i class="fa fa-plus" ></i></a> -->
			<a onclick="Livewire.emit('openModal', 'rechargement.create-rechargement')" class="btn-primary" style="float:right">Demander rechargement  <i class="fa fa-plus" ></i></a>
		</div><br><br>
	
		@livewire('rechargement.dropdown-status-component')
		@livewire('rechargement.rechargement-export-excel') 
    	@livewire('rechargement.rechargement-table')
	</div>
@endsection
