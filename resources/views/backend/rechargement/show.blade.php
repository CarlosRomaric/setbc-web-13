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
		<!-- <div class="max-w-7xl my-5">
			<label for="">Selectionnez le statut la liste des rechargement</label>
			<select wire:model="selectedStatus"  class="form-control my-4 block w-80 bg-gray-100 text-gray-700 border rounded py-3 px-4 mb-1" wire:onchange=updatedSelectedStatus($event.target.value)>
				<option value="tout">Tout</option>
				<option value="en attente">en attente</option>
				<option value="traité">traité</option>
			</select>
		</div> -->
    	@livewire('rechargement.rechargement-table')
	</div>
@endsection
