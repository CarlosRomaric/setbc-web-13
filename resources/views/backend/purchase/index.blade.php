@extends('backend.layouts.app')
@section('section-title')
	<b class="uppercase">{{ $path ?? ''}} Historique des achats</b>
@endsection
@section('content')
	<br>
	@if(!empty($agribusiness_id))
	<h4><b>{{ $agribusiness_name }}</b></h4>
	@endif
	<div class="max-w-sm p-4 my-4 overflow-hidden bg-white rounded shadow-xl">
		<div class="text-xl font-semibold text-green-700">Informations complementaires</div>
		<h1 class="pt-3 pb-2 font-semibold text-1xl text-red ">Nombre de sacs  : <b class="text-red-700 loading-message-bags-purchase-year-active">Chargement en cours...</b> <b class="text-red-700 result-bags-container-purchase-year-active"></b></h1>
		<h1 class="pt-3 pb-2 font-semibold text-1xl text-red ">Nombre de transactions : <b class="text-red-700 loading-messages-total-purchases">Chargement en cours...</b> <b class="text-red-700 result-container-total-purchases"></b></h1>

	</div>

    {{-- @livewire('purchase.advanced-purchase-filter') --}}

    @livewire('purchase.dropdown-type-purchase')




	@if(!empty($agribusiness_id))

		@livewire('purchase.index', ['agribusiness_id'=>$agribusiness_id])
	@else

		@livewire('purchase.index')

	@endif

	@push('scripts')
		<script src="{{ asset('js/stats.js') }}"></script>
	@endpush

@endsection

