@extends('backend.layouts.app')
@section('section-title') 
    <b class="uppercase">Historique des rechargements (Point de vente PUSH)</b>
@endsection
@section('content')
	
		
	<div class="py-5">
		<br>
    	@livewire('rechargement.rechargement-pos-table')
	</div>
@endsection