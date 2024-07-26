@extends('backend.layouts.app')
@section('section-title') 
	<b class="uppercase">{{ $path ?? ''}} Historique des achats</b>
@endsection
@section('content')
	<br>
	<h4><b>{{ $agribusiness_name }}</b></h4>

	<div class="bg-white p-4 rounded shadow-xl overflow-hidden max-w-sm my-4">
		<div class="font-semibold text-xl text-green-700">Informations complementaire</div>
		<h1 class="text-1xl text-red font-semibold pt-3 pb-2 ">Nombre de sacs  : <b class="text-red-700 loading-message-bags-purchase-year-active">Chargement en cours...</b> <b class="text-red-700 result-bags-container-purchase-year-active"></b></h1>
		<h1 class="text-1xl text-red font-semibold pt-3 pb-2 ">Nombre de transactions : <b class="text-red-700 loading-messages-total-purchases">Chargement en cours...</b> <b class="text-red-700 result-container-total-purchases"></b></h1>
		<h1 class="text-1xl text-red font-semibold pt-3 pb-2 ">Nombre de transactions en dépot vente : <b class="text-red-700 loading-messages-total-purchases-deposit-sale">Chargement en cours...</b> <b class="text-red-700 result-container-total-purchases-deposit-sale"></b></h1>
		
	</div>
    @livewire('purchase.dropdown-type-purchase')
	@livewire('purchase.index')
	@push('scripts')
		<script src="{{ asset('js/stats.js') }}"></script>
	@endpush
	
@endsection

