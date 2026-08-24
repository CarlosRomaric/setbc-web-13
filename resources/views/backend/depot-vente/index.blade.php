@extends('backend.layouts.app')
@section('section-title') 
    <!-- <button onclick="go_back()" class="btn btn-primary btn-sm"> <i class="fa fa-arrow-left"></i> </button> -->
   <b class="uppercase">Dépôt Vente </b> 
@endsection
@section('content')

<div class="bg-customPrimary-light p-4 rounded-lg shadow-xl overflow-hidden max-w-sm my-4">
    <h1 class="text-1xl text-gray-100 font-semibold pt-3 ">Montant total à régler : <b class="text-gray-100">{{ $montantTotal }}</b></h1><br>
    <h1 class="text-1xl text-gray-100 font-semibold  pb-2">Quantité total  dépôt vente : <b class="text-gray-100">{{ $quantiteTotal }} / 40 T</b></h1><br>
</div>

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
    @livewire('depot-vente.depotvente-table')
@endsection

@push('scripts')
<script>
    $("th.ar span").addClass("pl-4 pb-4");
    $("th.ap span").addClass("pl-4 pb-4");
    $("th.am span").addClass("pl-6");
    $("th.as span").addClass("pl-6 pb-4");
    $("th.ad span").addClass("pb-4");
    $("th.aa span").addClass("pl-5 pb-4");
</script>
    
@endpush