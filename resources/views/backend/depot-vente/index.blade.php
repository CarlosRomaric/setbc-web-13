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

    @livewire('depot-vente.depot-vente-excel')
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