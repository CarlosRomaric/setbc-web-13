@extends('backend.layouts.app')
@section('section-title') 
	<b class="uppercase">{{ $path ?? ''}} Historique des achats de la campagne {{ $year->name }} / {{ $year->speculation->speculation_name }}</b>
@endsection
@section('content')
	<br>
	@if(!empty($agribusiness_id))
	<h4><b>{{ $agribusiness_name }}</b></h4>
	@endif
	<div class="bg-white p-4 rounded shadow-xl overflow-hidden max-w-sm my-4">
		<div class="font-semibold text-xl text-green-700">Informations complementaire</div>
		<h1 class="text-1xl text-red font-semibold pt-3 pb-2 ">Nombre de sacs  : <b class="text-red-700 loading-message-bags-purchase-year-old"></b> <b class="text-red-700 result-bags-container-purchase-year-old"></b></h1>
		<h1 class="text-1xl text-red font-semibold pt-3 pb-2 ">Nombre de transactions : <b class="text-red-700 loading-messages-total-purchases-year-old"></b> <b class="text-red-700 result-container-total-purchases-year-old"></b></h1>
		
	</div>
    
    <!-- Filtre multi-critères avancé (identique à Purchase/PurchaseTable) -->
    @livewire('purchase.advanced-purchase-filter')

    <div class="flex justify-end pt-2 pb-4">
        <button
            onclick="Livewire.emit('triggerExport')"
            type="button"
            class="inline-flex items-center px-6 py-3 text-sm font-bold whitespace-nowrap text-white transition-all duration-200 rounded-md shadow-sm btn-green hover:bg-white hover:text-[#678635] hover:border-[#678635] border border-gray-400 focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2"
        >
            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
            </svg>
            Exporter
        </button>
    </div>

    {{-- @livewire('purchase.dropdown-type-purchase') --}}
	
	<?php 

			

	?>
	@if(!empty($agribusiness_id))
       
		@livewire('year.purchase-table', ['year'=>$year,'agribusiness_id'=>$agribusiness_id])
	@else
		
		@livewire('year.purchase-table', ['year'=>$year])

	@endif

	@push('scripts')
		<script>
			
			 	$('.loading-message-bags-purchase-year-old').html('<button class="class="custom-loader""></button>Chargement en cours...');
				
				// Faire la requête AJAX
				$.ajax({
					url: '/calculate-number-bags-purchase-year-old/{{$year->id}}',
					method: 'GET',
					dataType: 'json',
					success: function(data) {
						// Mettre à jour le conteneur du résultat avec les données reçues
						$('.result-bags-container-purchase-year-old').html(data.result);

						// Masquer le message de chargement
						$('.loading-message-bags-purchase-year-old').hide();

					},
					error: function(error) {
						
						console.error('Erreur :', error);
					}

				});

				$('.loading-messages-total-purchases-year-old').html('Chargement en cours...');

				// Faire la requête AJAX

				$.ajax({
					url: '/calculate-total-purchases-year-old/{{$year->id}}',
					method: 'GET',
					dataType: 'json',
					success: function(data) {
						// Mettre à jour le conteneur du résultat avec les données reçues
						$('.result-container-total-purchases-year-old').html(data.result);

						// Masquer le message de chargement
						$('.loading-messages-total-purchases-year-old').hide();
					},
					error: function(error) {
						console.error('Erreur :', error);
					}
				});
		</script>
	@endpush
	
@endsection

